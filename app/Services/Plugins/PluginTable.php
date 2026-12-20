<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Services\Plugins;

use Illuminate\Database\Query\Builder;

/**
 * Deliberately small query surface: no joins, from(), raw SQL, or connection access.
 */
final class PluginTable
{
    private Builder $query;

    public function __construct(Builder $query)
    {
        $this->query = $query;
    }

    public function select(string ...$columns): self
    {
        $this->query->select(...$columns);
        return $this;
    }

    public function where(string $column, mixed $operator, mixed $value = null, string $boolean = 'and'): self
    {
        if (func_num_args() === 2) {
            $this->query->where($column, $operator);
        } else {
            $this->query->where($column, $operator, $value, $boolean);
        }
        return $this;
    }

    public function whereIn(string $column, array $values): self
    {
        $this->query->whereIn($column, $values);
        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        if (!in_array(strtolower($direction), ['asc', 'desc'], true)) {
            throw new \InvalidArgumentException('Invalid sort direction.');
        }
        $this->query->orderBy($column, $direction);
        return $this;
    }

    public function limit(int $limit): self
    {
        if ($limit < 0 || $limit > 10000) {
            throw new \InvalidArgumentException('Invalid query limit.');
        }
        $this->query->limit($limit);
        return $this;
    }

    public function get(array $columns = ['*']): \Illuminate\Support\Collection
    {
        return $this->query->get($columns);
    }

    public function first(array $columns = ['*']): ?object
    {
        return $this->query->first($columns);
    }

    public function insert(array $values): bool
    {
        return $this->query->insert($values);
    }

    public function update(array $values): int
    {
        return $this->query->update($values);
    }

    public function delete(): int
    {
        return $this->query->delete();
    }

    public function count(string $column = '*'): int
    {
        return (int) $this->query->count($column);
    }

    public function exists(): bool
    {
        return $this->query->exists();
    }
}
