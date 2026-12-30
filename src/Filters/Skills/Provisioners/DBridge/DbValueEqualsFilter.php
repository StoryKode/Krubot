<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\DBridge;

use Illuminate\Support\Facades\DB;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\Result;

final class DbValueEqualsFilter extends DBSeeFilter
{
    private function __construct(
        protected readonly string $table,
        private readonly string $column,
        protected readonly mixed $whereBuilder,
        private readonly mixed $expected,
        protected readonly ?string $connection = null,
    ) {}

    public static function make(
        string $table,
        string $column,
        mixed $whereBuilder,
        mixed $expected,
        ?string $connection = null,
    ) {
        return new self($table, $column, $whereBuilder, $expected, $connection);
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $where = ($this->whereBuilder)($update, $context);
        $q = $this->connection
            ? DB::connection($this->connection)->table($this->table)
            : DB::table($this->table);
        if (is_array($where)) {
            foreach ($where as $col => $val) { $q->where($col, $val); }
        }
        return $q->value($this->column) == $this->expected;
    }
}
