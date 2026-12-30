<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\DBridge;

use Illuminate\Support\Facades\DB;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\Result;

final class DbNotExistsFilter extends DBSeeFilter
{
    private function __construct(
        protected readonly string $table,
        protected readonly mixed $whereBuilder,
        protected readonly ?string $connection = null,
    ) {}

    public static function make(
        string $table,
        mixed $whereBuilder,
        ?string $connection = null,
    ) {
        return new self($table, $whereBuilder, $connection);
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $where = ($this->whereBuilder)($update, $context);
        if (!is_array($where) || $where === []) { return true; }
        $q = $this->connection
            ? DB::connection($this->connection)->table($this->table)
            : DB::table($this->table);
        foreach ($where as $col => $val) { $q->where($col, $val); }
        return !$q->exists();
    }
}
