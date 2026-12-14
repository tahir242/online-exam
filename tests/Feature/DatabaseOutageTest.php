<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** When the database cannot be reached users get a calm 503 page, never a stack trace. */
class DatabaseOutageTest extends TestCase
{
    private function breakDatabase(): void
    {
        config([
            'app.debug' => false,
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 1, // nothing listens here: connection refused
            'database.connections.mysql.options' => [\PDO::ATTR_TIMEOUT => 2],
        ]);
        DB::purge('mysql');
    }

    public function test_pages_show_a_friendly_page_without_details(): void
    {
        $this->breakDatabase();
        $response = $this->get('/verify?code=ABCD-1234-EFGH');

        $response->assertStatus(503)->assertHeader('Retry-After')->assertSee('cannot reach the database');
        $response->assertDontSee('SQLSTATE')->assertDontSee('PDOException')->assertDontSee(config('database.connections.mysql.username'));
    }

    public function test_exam_client_requests_get_json(): void
    {
        $this->breakDatabase();

        $this->getJson('/verify?code=ABCD-1234-EFGH')->assertStatus(503)->assertJson(['retry' => true]);
    }
}
