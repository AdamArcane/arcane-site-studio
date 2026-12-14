<?php

use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature/Admin', 'Feature/Builder');

/**
 * Sort object keys at every depth so strict assertions on stored JSON pass on
 * MySQL, which does not keep key order. List order is unchanged.
 */
function sortKeys(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }

    ksort($value);

    return array_map(sortKeys(...), $value);
}
