<?php

namespace Tests\Feature;

use App\Models\DataTransfer;
use App\Models\User;
use App\Support\Spreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** Real XLSX files through the full upload → map/validate → preview → import → failed-rows cycle. */
class ImportExportTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function xlsx(array $headers, array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        Spreadsheet::write($path, $headers, $rows);

        return new UploadedFile($path, 'users.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_user_import_validates_rows_and_reports_failures(): void
    {
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $this->makeUser(User::ROLE_STUDENT, ['username' => 'existing.user']);

        // "Full Name" and "Login" are recognised through column aliases.
        $file = $this->xlsx(['Full Name', 'Login', 'Email', 'Password', 'Role'], [
            ['Ayesha Khan', 'ayesha.khan', 'ayesha@example.test', 'Strong-pass-1', 'student'],
            ['Bilal Ahmed', 'bilal.ahmed', 'not-an-email', '', ''],
            ['Dup In File', 'ayesha.khan', '', '', ''],
            ['Existing', 'existing.user', '', '', ''],
            ['Sneaky', 'sneaky', '', '', 'super-admin'],
            ['', 'no.name', '', '', ''],
        ]);

        $this->actingAs($admin)->post(route('admin.users.import.upload'), [
            'file' => $file, 'options' => ['existing' => 'skip', 'default_role' => 'student', 'send_welcome' => 0],
        ])->assertRedirect();
        $transfer = DataTransfer::latest('id')->firstOrFail();
        $this->assertSame('previewed', $transfer->status);

        $this->actingAs($admin)->get(route('admin.users.import.preview', $transfer))->assertOk()
            ->assertSee('ayesha.khan')->assertSee('not-an-email');

        $this->actingAs($admin)->post(route('admin.users.import.process', $transfer), ['action' => 'import'])->assertRedirect();
        $transfer->refresh();
        $this->assertSame('completed', $transfer->status);

        $this->assertTrue(Hash::check('Strong-pass-1', User::where('username', 'ayesha.khan')->value('password')));
        $this->assertTrue(User::where('username', 'ayesha.khan')->first()->hasRole(User::ROLE_STUDENT));
        $this->assertFalse(User::where('username', 'bilal.ahmed')->exists(), 'Invalid e-mail row is rejected.');
        $this->assertFalse(User::where('username', 'sneaky')->first()?->hasRole(User::ROLE_SUPER_ADMIN) ?? false, 'Imports can never create super administrators.');
        $this->assertFalse(User::where('username', 'no.name')->exists());
        // 1 created, 1 skipped (existing user, "skip" chosen), 4 rejected (bad e-mail, duplicate in file, forbidden role, no name).
        // Compared without key order: MySQL JSON columns normalise key order, MariaDB keeps it.
        $result = $transfer->summary['result'];
        ksort($result);
        $this->assertSame(['create' => 1, 'failed' => 4, 'skip' => 1, 'update' => 0], $result);
        $this->assertSame(4, $transfer->failed_rows);

        // The failed-rows workbook is a real XLSX containing the error column.
        $this->assertNotNull($transfer->result_path);
        $download = $this->actingAs($admin)->get(route('transfers.download', $transfer));
        $download->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'dl').'.xlsx';
        file_put_contents($tmp, $download->streamedContent());
        $sheet = Spreadsheet::read($tmp);
        $this->assertContains('error', $sheet['headers']); // headers are normalised to keys

        // A processed import cannot be processed twice.
        $this->actingAs($admin)->post(route('admin.users.import.process', $transfer), ['action' => 'import'])->assertSessionHas('error');
    }

    public function test_template_and_export_are_real_workbooks_and_permissioned(): void
    {
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $examiner = $this->makeUser(User::ROLE_EXAMINER);

        $template = $this->actingAs($admin)->get(route('admin.users.import.template'))->assertOk();
        $this->assertSame('PK', substr(file_get_contents($template->baseResponse->getFile()->getPathname()), 0, 2));

        $this->actingAs($admin)->get(route('admin.users.export'))->assertOk();
        $this->actingAs($examiner)->get(route('admin.users.export'))->assertForbidden();
        $this->actingAs($examiner)->get(route('admin.users.import'))->assertForbidden();
    }

    public function test_paper_export_includes_keys_only_for_authorised_roles(): void
    {
        $paper = $this->makePaper();
        $coordinator = $this->makeUser(User::ROLE_COORDINATOR);
        $examiner = $this->makeUser(User::ROLE_EXAMINER);

        // Examiners have no export permission at all.
        $this->actingAs($examiner)->get(route('admin.papers.export', [$paper, 'questions']))->assertForbidden();
        // Staff who may export but not see keys get the questions only.
        $exporter = $this->makeUser(User::ROLE_INVIGILATOR);
        $exporter->givePermissionTo(['papers.view', 'papers.export']);
        $this->actingAs($exporter)->get(route('admin.papers.export', [$paper, 'answer_key']))->assertForbidden();
        $this->actingAs($exporter)->get(route('admin.papers.export', [$paper, 'complete']))->assertForbidden();
        $questions = $this->actingAs($exporter)->get(route('admin.papers.export', [$paper, 'questions']))->assertOk();
        $this->assertStringNotContainsString('Correct', $this->allCells($questions->baseResponse->getFile()->getPathname()));

        $keys = $this->actingAs($coordinator)->get(route('admin.papers.export', [$paper, 'answer_key']))->assertOk();
        $this->assertStringContainsString('Correct option(s)', $this->allCells($keys->baseResponse->getFile()->getPathname()));
    }

    private function allCells(string $path): string
    {
        $reader = new Reader;
        $reader->open($path);
        $out = '';
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $out .= implode('|', $row->toArray())."\n";
            }
        }
        $reader->close();

        return $out;
    }
}
