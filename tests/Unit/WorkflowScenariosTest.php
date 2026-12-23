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
        $scenarios = self::load('tests/scenarios/workflow.json');
        $limit = $scenarios['limit'];
        $requester = $this->user($case['requester']);

        // A case may bring its own steps (e.g. a named-user receiver) instead of the process's seed steps.
        $process = $config['processes'][$case['process']];
        if (isset($case['steps'])) {
            $process['steps'] = $case['steps'];
        }
        $steps = Rules::route($process, $case['value'], $limit);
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

        if (isset($case['receivers'])) {
            $inactive = $case['inactive'] ?? [];
            $active = [];
            foreach (array_keys($scenarios['users']) as $name) {
                if (! in_array($name, $inactive, true)) {
                    $active[] = $this->user($name);
                }
            }
            $ids = array_column(Rules::receivers($pendingStep, $active, $requester, $case['station']), 'id');
            $nameById = array_flip(array_map(fn (array $user) => $user['id'], $scenarios['users']));
            $names = array_map(fn (int $id) => $nameById[$id], $ids);
            $this->assertSame($case['receivers'], $names, 'receivers');
        }
    }

    public static function dueCases(): array
    {
        $cases = [];
        foreach (self::load('tests/scenarios/workflow.json')['due'] as $case) {
            $cases["{$case['from']} + {$case['days']}"] = [$case];
        }

        return $cases;
    }

    #[DataProvider('dueCases')]
    public function test_due_at(array $case): void
    {
        $this->assertSame($case['expected'], Rules::dueAt($case['from'], $case['days']));
    }

    public static function overdueCases(): array
    {
        $cases = [];
        foreach (self::load('tests/scenarios/workflow.json')['overdue'] as $case) {
            $cases[$case['name']] = [$case];
        }

        return $cases;
    }

    #[DataProvider('overdueCases')]
    public function test_overdue(array $case): void
    {
        $this->assertSame($case['expected'], Rules::isOverdue(['status' => $case['status'], 'due_at' => $case['due_at']], $case['now']));
    }

    public static function setupCases(): array
    {
        $cases = [];
        foreach (self::load('tests/scenarios/workflow.json')['setup'] as $case) {
            $cases[$case['name']] = [$case];
        }

        return $cases;
    }

    #[DataProvider('setupCases')]
    public function test_setup_validation(array $case): void
    {
        $config = self::load('config/workflows.json');
        $inactive = $case['inactive'] ?? [];
        $users = [];
        foreach (array_keys(self::load('tests/scenarios/workflow.json')['users']) as $name) {
            $users[] = [...$this->user($name), 'active' => ! in_array($name, $inactive, true)];
        }
        $result = Rules::validateSetup($case['steps'], [
            'required' => $case['required'],
            'permissions' => array_keys($config['permissions']),
            'users' => $users,
            'stations' => $config['stations'],
        ]);
        $this->assertSame($case['errors'], $result['errors'], 'errors');
        $this->assertSame($case['warnings'], $result['warnings'], 'warnings');
    }
}
