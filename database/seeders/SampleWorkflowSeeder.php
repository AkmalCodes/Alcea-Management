<?php

namespace Database\Seeders;

use App\Http\Controllers\AssetController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\RequestController;
use App\Models\Asset;
use App\Models\Inventory;
use App\Models\User;
use App\Models\WorkflowRequest;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Replays data/story.php through the same controllers the screens call, with the clock set back for each step,
 * so tasks, due dates, overdue flags, dashboards and the transaction log all hold realistic history.
 * Run after DatabaseSeeder's team, stock and assets (DatabaseSeeder calls it outside tests).
 */
class SampleWorkflowSeeder extends Seeder
{
    /** @var array<string, int> story key => workflow request id */
    private array $requests = [];

    public function run(): void
    {
        $story = require __DIR__.'/data/story.php';
        $realNow = Carbon::now();

        try {
            // Oldest first; steps at the same moment keep their written order (sort is stable).
            $steps = array_map(fn ($step) => [...$step, 'time' => self::stepTime($step['at'], $realNow)], $story['steps']);
            usort($steps, fn ($a, $b) => $a['time']->getTimestamp() <=> $b['time']->getTimestamp());
            foreach ($steps as $index => $step) {
                Carbon::setTestNow($step['time']);
                $this->play($step, $index);
            }
        } finally {
            Carbon::setTestNow();
            Auth::forgetUser();
        }
    }

    /** [days ago, 'HH:MM'] or ['minutes' => N] -> a moment in the past, in the app's time zone. */
    public static function stepTime(array $at, Carbon $now): Carbon
    {
        if (isset($at['minutes'])) {
            return $now->copy()->subMinutes($at['minutes']);
        }
        [$hour, $minute] = array_map('intval', explode(':', $at[1]));

        return $now->copy()->subDays($at[0])->setTime($hour, $minute);
    }

    private function play(array $step, int $index): void
    {
        $user = User::where('email', $step['as'])->firstOrFail();
        $request = $this->requests[$step['key']] ?? null;

        $result = match ($step['do']) {
            'adjust' => $this->callAs($user, InventoryController::class, 'adjust', ['change' => $step['change'], 'reason' => $step['reason']], ['inventory' => $this->item($step['item'])]),
            'count' => $this->callAs($user, InventoryController::class, 'count', ['counted' => $step['counted'], 'reason' => $step['reason']], ['inventory' => $this->item($step['item'])]),
            'damage' => $this->callAs($user, AssetController::class, 'damage', ['reason' => $step['reason']], ['asset' => $this->asset($step['asset'])]),
            'dispose' => $this->callAs($user, AssetController::class, 'dispose', ['method' => $step['method'], 'reason' => $step['reason']], ['asset' => $this->asset($step['asset'])]),
            'act' => $this->callAs($user, RequestController::class, 'act', array_filter(['decision' => $step['decision'], 'remark' => $step['remark'] ?? null, 'fields' => $step['fields'] ?? null], fn ($value) => $value !== null), ['workflowRequest' => $this->request($request, $step)]),
            'resubmit' => $this->callAs($user, RequestController::class, 'resubmit', array_filter(['amount' => $step['amount'] ?? null, 'remark' => $step['remark'] ?? null], fn ($value) => $value !== null), ['workflowRequest' => $this->request($request, $step)]),
            'cancel' => $this->callAs($user, RequestController::class, 'cancel', ['remark' => $step['remark'] ?? null], ['workflowRequest' => $this->request($request, $step)]),
            default => throw new RuntimeException("Story step $index: unknown action {$step['do']}"),
        };

        $id = $result['request']['id'] ?? null;
        if (! $id) {
            throw new RuntimeException("Story step $index ({$step['key']}) did not return a request: ".json_encode($result));
        }
        $this->requests[$step['key']] = $id;
    }

    /** Calls a controller action as $user, the way a JSON request from the screen would. */
    private function callAs(User $user, string $controller, string $method, array $data, array $parameters): array
    {
        Auth::setUser($user);
        $request = Request::create('/', 'POST', $data, server: ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1']);
        $request->setUserResolver(fn () => $user);
        app()->instance('request', $request);

        return app()->call([app($controller), $method], ['request' => $request, ...$parameters])->getData(true);
    }

    private function item(string $name): Inventory
    {
        return Inventory::where('name', $name)->firstOrFail();
    }

    private function asset(string $tag): Asset
    {
        return Asset::where('tag', $tag)->firstOrFail();
    }

    private function request(?int $id, array $step): WorkflowRequest
    {
        return WorkflowRequest::findOrFail($id ?? throw new RuntimeException("Story step for {$step['key']} acts before the request exists"));
    }

    /** story key => request id, for tests. */
    public function requestIds(): array
    {
        return $this->requests;
    }
}
