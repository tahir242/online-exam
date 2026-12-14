<?php

namespace App\Services\Transfer;

use App\Models\User;

/**
 * One Excel import type (users, questions, registrations…). Validation is run twice:
 * once for the preview and again, against the current database, when the import is processed.
 */
abstract class Importer
{
    /** The user the import runs for (the uploader); set before prepare() so rows can be checked against their rights. */
    protected ?User $actor = null;

    public function actingAs(?User $actor): static
    {
        $this->actor = $actor;

        return $this;
    }

    abstract public function type(): string;

    abstract public function title(): string;

    /**
     * Columns: key => ['label' => …, 'required' => bool, 'help' => …, 'example' => …, 'aliases' => [...]].
     *
     * @return array<string, array<string, mixed>>
     */
    abstract public function columns(): array;

    /** Validation rules for the options chosen on the upload form. */
    public function optionRules(): array
    {
        return [];
    }

    /** Load lookups before validating rows (called once per pass). */
    public function prepare(array $options): void {}

    /**
     * Validate and normalise one row. $seen carries state across rows to detect in-file duplicates.
     *
     * @return array{errors: list<string>, data: ?array, action: string} action = create|update|skip
     */
    abstract public function validateRow(array $values, array $options, array &$seen): array;

    /** Persist a validated row (runs inside a transaction). Returns create|update|skip. */
    abstract public function persist(array $data, array $options, User $by): string;

    /** Example rows for the template. */
    public function exampleRows(): array
    {
        return [array_map(fn ($c) => $c['example'] ?? '', $this->columns())];
    }

    /** Called after a successful process run (e.g. to send notifications). */
    public function finished(array $options, User $by, array $counts): void {}

    protected function ok(array $data, string $action = 'create'): array
    {
        return ['errors' => [], 'data' => $data, 'action' => $action];
    }

    protected function fail(array $errors): array
    {
        return ['errors' => array_values($errors), 'data' => null, 'action' => 'skip'];
    }
}
