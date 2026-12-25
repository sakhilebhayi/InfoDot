<?php

namespace App\Support;

/**
 * Which departments to start with, by how many people the business employs. A suggestion only: the business confirms it once and changes
 * anything afterwards. Smaller businesses run several departments inside one, so they see fewer.
 */
final class DepartmentSizes
{
    /**
     * @return array<string, array{joined_to: string|null, plain: bool}> by department key, those that stand on their own first
     */
    public static function suggest(int $employees): array
    {
        $alone = match (true) {
            $employees < 1 => ['executive', 'finance', 'sales', 'operations', 'legal'],
            $employees <= 10 => ['executive', 'finance', 'people', 'sales', 'operations', 'legal'],
            $employees <= 50 => ['executive', 'administration', 'finance', 'people', 'sales', 'operations', 'legal'],
            $employees <= 250 => array_values(array_diff(array_keys(Departments::all()), ['projects', 'research'])),
            default => array_keys(Departments::all()),
        };
        $inside = $employees > 50 ? [] : [
            'administration' => 'executive',
            'marketing' => 'sales',
            'procurement' => 'operations',
            'service' => 'sales',
            'it' => in_array('administration', $alone, true) ? 'administration' : 'executive',
            'research' => 'executive',
        ];
        $suggested = [];

        foreach ($alone as $key) {
            // A person working alone reads "Money" and "My work"; up to ten people, only "Customers" stays plain.
            $suggested[$key] = ['joined_to' => null, 'plain' => $employees < 1 || ($employees <= 10 && $key === 'sales')];
        }

        foreach (array_diff_key($inside, $suggested) as $key => $in) {
            $suggested[$key] = ['joined_to' => $in, 'plain' => false];
        }

        return $suggested;
    }
}
