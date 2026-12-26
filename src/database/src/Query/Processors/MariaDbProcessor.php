<?php

declare(strict_types=1);

namespace Hypervel\Database\Query\Processors;

use Override;

use function array_map;
use function preg_match;
use function str_starts_with;
use function strtr;

class MariaDbProcessor extends MySqlProcessor
{
    #[Override]
    public function processColumns(array $results, string $sql = ''): array
    {
        // Unlike Laravel, a column with no default reports null. MariaDB reports the text NULL for one
        // that is nullable, and quotes a default that is the string 'NULL', so the bare text means none.
        return array_map(function (array $column): array {
            if ($column['default'] === 'NULL') {
                $column['default'] = null;
            }

            $column['default_literal'] = $this->literalDefault($column['default']);

            return $column;
        }, parent::processColumns($results, $sql));
    }

    /**
     * Get the text of a column default written as a plain number or a quoted string.
     *
     * MariaDB quotes a string and doubles a quote and a backslash inside it. A default with any
     * other backslash sequence is left as an expression.
     */
    #[Override]
    protected function literalDefault(?string $default): ?string
    {
        if ($default === null || ! str_starts_with($default, "'")) {
            return parent::literalDefault($default);
        }

        return preg_match("/^'((?:[^'\\\\]|''|\\\\\\\\)*)'$/D", $default, $matches) === 1
            ? strtr($matches[1], ["''" => "'", '\\\\' => '\\'])
            : null;
    }
}
