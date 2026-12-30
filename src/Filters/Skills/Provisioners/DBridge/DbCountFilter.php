<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\DBridge;

use Illuminate\Support\Facades\DB;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\Result;
use LogicException;

final class DbCountFilter extends DBSeeFilter
{
    private function __construct(
        protected readonly string $table,
        protected readonly mixed $whereBuilder,
        private readonly ?int $minCount,
        private readonly ?int $maxCount,
        protected readonly ?string $connection = null,
    ) {
        // ── Construction-time guards: fail loud, not silent ────────────
        if ($minCount === null && $maxCount === null) {
            throw new LogicException(
                'DbCountFilter requires at least one bound. '
                . 'Use DbExistsFilter for pure existence checks.'
            );
        }
        if ($minCount !== null && $maxCount !== null && $minCount > $maxCount) {
            throw new LogicException(
                "DbCountFilter range is empty: minCount ({$minCount}) > maxCount ({$maxCount})."
            );
        }
    }

    /**
     * Named-args-first factory. All four call shapes are legal:
     *
     *   DbCountFilter::make('users', $wb)                          // >= 1  (BC default)
     *   DbCountFilter::make('users', $wb, minCount: 5)             // >= 5
     *   DbCountFilter::make('users', $wb, minCount: null, maxCount: 10)  // <= 10
     *   DbCountFilter::make('users', $wb, minCount: 3, maxCount: 7)      // 3..7 inclusive
     *
     * @param  ?int $minCount Lower bound (inclusive). NULL = no lower bound.
     *                         Default 1 preserves pre-RC.10 semantics.
     * @param  ?int $maxCount Upper bound (inclusive). NULL = no upper bound.
    */
    public static function make(
        string $table,
        mixed $whereBuilder,
        ?int $minCount = 1,
        ?int $maxCount = null,
        ?string $connection = null,
    ) {
        return new self($table, $whereBuilder, $minCount, $maxCount, $connection);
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

        $count = $q->count();

        if ($this->minCount !== null && $count < $this->minCount) {
            return false;
        }
        if ($this->maxCount !== null && $count > $this->maxCount) {
            return false;
        }

        return true;
    }

    // ── Introspection DX — useful for tests, __toString, debugging ────

    public function getMinCount(): ?int   { return $this->minCount; }
    public function getMaxCount(): ?int   { return $this->maxCount; }

    public function isLowerBounded(): bool { return $this->minCount !== null; }
    public function isUpperBounded(): bool { return $this->maxCount !== null; }
    public function isRange(): bool        { return $this->minCount !== null && $this->maxCount !== null; }
}
