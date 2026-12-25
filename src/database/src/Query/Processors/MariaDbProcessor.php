<?php

declare(strict_types=1);

namespace Hypervel\Database\Query\Processors;

use Override;

use function array_map;

class MariaDbProcessor extends MySqlProcessor
{
    #[Override]
    public function processColumns(array $results, string $sql = ''): array
    {
        // Unlike Laravel, a column with no default reports null. MariaDB reports the text NULL for one
        // that is nullable, and quotes a default that is the string 'NULL', so the bare text means none.
        return array_map(static function (array $column): array {
            if ($column['default'] === 'NULL') {
                $column['default'] = null;
            }

            return $column;
        }, parent::processColumns($results, $sql));
    }
}
