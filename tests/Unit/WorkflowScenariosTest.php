<?php

namespace Tests\Unit;

use App\Workflow\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The shared approval scenarios (tests/scenarios/workflow.json) against the PHP rules.
 * tests/js/workflow-core.test.js runs the same file against the demo's JavaScript rules.
 */
class WorkflowScenariosTest extends TestCase
{
    private static function load(string $path): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 2).'/'.$path), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function scenarios(): array
    {
        $cases = [];
        foreach (self::load('tests/scenarios/workflow.json')['cases'] as $case) {
            $cases[$case['name']] = [$case];
        }

        return $cases;
    }

    private function user(string $name): array
    {
        $config = self::load('config/workflows.json');
        $base = self::load('tests/scenarios/workflow.json')['users'][$name];
        $role = $config['roles'][$base['role']];

        return [
            'id' => $base['id'],
            'station' => $base['station'],
            'permissions' => $role['permissions'] === '*' ? array_keys($config['permissions']) : $role['permissions'],
        ];
    }

    #[DataProvider('scenarios')]
    public function test_scenario(array $case): void
    {
        $config = self::load('config/workflows.json');
        $limit = self::load('tests/scenarios/workflow.json')['limit'];
        $requester = $this->user($case['requester']);

        $steps = Rules::route($config['processes'][$case['process']], $case['value'], $limit);
        $this->assertSame($case['route'], array_column($steps, 'code'), 'route');

        $first = Rules::nextPending($steps, 0, $requester, $case['station']);
        $this->assertSame($case['auto'], array_column($first['auto'], 'code'), 'automatic steps');

        $chain = [];
        $result = $first;
        while (true) {
            $chain[] = $result['pending'] === -1 ? null : $steps[$result['pending']]['code'];
            if ($result['pending'] === -1) {
                break;
            }
            $result = Rules::nextPending($steps, $result['pending'] + 1, $requester, $case['station']);
        }
        $this->assertSame($case['chain'], $chain, 'chain');

        $pendingStep = $first['pending'] === -1 ? null : $steps[$first['pending']];
        foreach ($case['canAct'] ?? [] as $name => $expected) {
            $this->assertSame($expected, Rules::canAct($pendingStep, $this->user($name), $requester, $case['station']), "canAct $name");
        }
    }
}
