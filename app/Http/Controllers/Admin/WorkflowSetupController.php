<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkflowRequest;
use App\Models\WorkflowVersion;
use App\Support\Audit;
use App\Support\Permissions;
use App\Workflow\Definitions;
use App\Workflow\Rules;
use App\Workflow\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Workflow setup ("workflow.manage"): edit a process's steps as a draft, publish it as a new version,
 * look at old versions and copy one back into a draft (rollback). Requests keep the version they
 * were raised on, so publishing never changes a request already on its way.
 *
 * The same checks run in the demo (LocalApi) through Rules::validateSetup / workflow-core.js.
 */
class WorkflowSetupController extends Controller
{
    public function view(): View
    {
        return view('admin.workflows');
    }

    /** Every process with its live version, plus what the editor needs (permissions, people, roles). */
    public function data(): JsonResponse
    {
        return response()->json($this->overview());
    }

    public function show(string $process): JsonResponse
    {
        $this->known($process);

        return response()->json($this->detail($process));
    }

    /** Save the draft (made on first save). Errors block the save; warnings come back with it. */
    public function saveDraft(Request $request, string $process): JsonResponse
    {
        $this->known($process);
        $fields = $request->validate(['steps' => ['present', 'array'], 'note' => ['nullable', 'string', 'max:255']]);
        $steps = $this->clean($process, $fields['steps']);
        if ($refusal = $this->check($process, $steps)) {
            return $refusal;
        }

        $draft = $this->draft($process) ?? new WorkflowVersion([
            'process' => $process,
            'version' => (int) WorkflowVersion::where('process', $process)->max('version') + 1,
            'status' => WorkflowVersion::DRAFT,
            'created_by' => $request->user()->id,
        ]);
        $isNew = ! $draft->exists;
        $draft->fill(['steps' => $steps, 'note' => $fields['note'] ?? $draft->note])->save();
        Audit::record('workflow_setup.draft_saved', ($isNew ? 'Started' : 'Saved')." draft v{$draft->version} of ".$this->label($process),
            subject: $draft, after: ['steps' => $this->stepNames($steps)]);

        return response()->json(['message' => 'Draft saved.', ...$this->detail($process)]);
    }

    /** The draft becomes the live version; the old live version is retired (still viewable). */
    public function publish(Request $request, string $process): JsonResponse
    {
        $this->known($process);
        $fields = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $draft = $this->draft($process);
        if (! $draft) {
            return $this->refuse('There is no draft to publish. Edit the steps first.');
        }
        $steps = $this->clean($process, $draft->steps);
        if ($refusal = $this->check($process, $steps)) {
            return $refusal;
        }

        DB::transaction(function () use ($request, $process, $draft, $steps, $fields) {
            $live = Definitions::published($process);
            $live->update(['status' => WorkflowVersion::RETIRED]);
            $draft->update([
                'steps' => $steps,
                'status' => WorkflowVersion::PUBLISHED,
                'note' => $fields['note'] ?? $draft->note,
                'published_by' => $request->user()->id,
                'published_at' => now(),
            ]);
            Audit::record('workflow_setup.published', "Published v{$draft->version} of ".$this->label($process),
                subject: $draft,
                before: ['version' => $live->version, 'steps' => $this->stepNames($live->steps)],
                after: ['version' => $draft->version, 'steps' => $this->stepNames($steps)]);
        });

        return response()->json(['message' => "Version {$draft->version} is live. New requests use it; open ones keep theirs.", ...$this->detail($process)]);
    }

    public function discard(string $process): JsonResponse
    {
        $this->known($process);
        $draft = $this->draft($process);
        if ($draft && ! $draft->requests()->exists()) {
            Audit::record('workflow_setup.draft_discarded', "Discarded draft v{$draft->version} of ".$this->label($process), subject: $draft);
            $draft->delete();
        }

        return response()->json(['message' => 'Draft discarded.', ...$this->detail($process)]);
    }

    /** Rollback: the steps of an older (or the live) version become the draft, ready to publish. */
    public function copy(Request $request, string $process, WorkflowVersion $version): JsonResponse
    {
        $this->known($process);
        abort_unless($version->process === $process, 404);
        $draft = $this->draft($process) ?? new WorkflowVersion([
            'process' => $process,
            'version' => (int) WorkflowVersion::where('process', $process)->max('version') + 1,
            'status' => WorkflowVersion::DRAFT,
            'created_by' => $request->user()->id,
        ]);
        $draft->fill(['steps' => $version->steps, 'note' => "Copy of v{$version->version}"])->save();
        Audit::record('workflow_setup.copied', "Copied v{$version->version} of ".$this->label($process)." into draft v{$draft->version}",
            subject: $draft, after: ['steps' => $this->stepNames($version->steps)]);

        return response()->json(['message' => "Version {$version->version} copied into the draft. Publish it to make it live.", ...$this->detail($process)]);
    }

    public function saveLimit(Request $request): JsonResponse
    {
        $fields = $request->validate(['approval_limit' => ['required', 'numeric', 'min:0', 'max:1000000']]);
        $before = Setting::approvalLimit();
        $after = round((float) $fields['approval_limit'], 2);
        Setting::put(Setting::APPROVAL_LIMIT, $after);
        if ($before != $after) {
            Audit::record('setting.approval_limit', 'Approval limit RM'.number_format($before, 2).' to RM'.number_format($after, 2),
                before: ['approval_limit' => $before], after: ['approval_limit' => $after]);
        }

        return response()->json(['message' => 'Approval limit saved.', ...$this->overview()]);
    }

    // ------------------------------------------------------------------

    private function overview(): array
    {
        $open = WorkflowRequest::where('status', WorkflowRequest::PENDING)
            ->selectRaw('process, workflow_version_id, count(*) as total')
            ->groupBy('process', 'workflow_version_id')->get();

        return [
            'processes' => collect(Definitions::processes())->map(function (array $config, string $code) use ($open) {
                $live = Definitions::published($code);

                return [
                    'code' => $code,
                    'label' => $config['label'],
                    'live_version' => $live->version,
                    'steps' => count($live->steps),
                    'has_draft' => (bool) $this->draft($code),
                    'open_requests' => (int) $open->where('process', $code)->sum('total'),
                ];
            })->values(),
            'permissions' => collect(Permissions::all())->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values(),
            'stations' => collect(Permissions::stations())->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values(),
            'roles' => Role::orderBy('id')->get()->map(fn (Role $role) => ['name' => $role->role_name, 'permissions' => $role->permissionCodes()]),
            'users' => User::orderBy('name')->get()->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'active' => $user->active]),
            'approval_limit' => Setting::approvalLimit(),
            'self_rules' => config('workflows.self_rules'),
        ];
    }

    private function detail(string $process): array
    {
        $live = Definitions::published($process);
        $draft = $this->draft($process);
        $open = WorkflowRequest::where('process', $process)->where('status', WorkflowRequest::PENDING)
            ->selectRaw('workflow_version_id, count(*) as total')->groupBy('workflow_version_id')->pluck('total', 'workflow_version_id');

        $present = fn (WorkflowVersion $version) => [
            'id' => $version->id,
            'version' => $version->version,
            'status' => $version->status,
            'note' => $version->note,
            'steps' => array_map([Definitions::class, 'normaliseStep'], $version->steps),
            'published_at' => $version->published_at?->toIso8601String(),
            'published_by' => $version->publisher?->name,
            'open_requests' => (int) ($open[$version->id] ?? 0),
        ];
        $editing = $draft ?? $live;

        return [
            'process' => [
                'code' => $process,
                'label' => $this->label($process),
                'required' => $this->required($process),
            ],
            'live' => $present($live),
            'draft' => $draft ? $present($draft) : null,
            'versions' => WorkflowVersion::with('publisher')->where('process', $process)->where('status', '!=', WorkflowVersion::DRAFT)
                ->orderByDesc('version')->get()->map($present),
            'warnings' => Rules::validateSetup(array_map([Definitions::class, 'normaliseStep'], $editing->steps), $this->context($process))['warnings'],
        ];
    }

    /** Keep only the fields a step may have, in one shape; new steps get a code from their name. */
    private function clean(string $process, array $steps): array
    {
        $required = $this->required($process);
        $codes = [];
        $out = [];
        foreach (array_values($steps) as $step) {
            $step = is_array($step) ? $step : [];
            $label = trim((string) ($step['label'] ?? ''));
            $code = (string) ($step['code'] ?? '');
            // A form step's code links it to its form, so only the process's own form steps may use one.
            $valid = preg_match('/^[a-z][a-z0-9_]{0,30}$/', $code)
                && (! in_array($code, Definitions::FORM_STEPS, true) || in_array($code, $required, true))
                && ! in_array($code, $codes, true);
            if (! $valid) {
                $base = Str::of($label)->lower()->ascii()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(24, '')->toString() ?: 'step';
                $base = preg_match('/^[a-z]/', $base) ? $base : "step_{$base}";
                $code = $base;
                for ($i = 2; in_array($code, $codes, true) || in_array($code, Definitions::FORM_STEPS, true); $i++) {
                    $code = "{$base}_{$i}";
                }
            }
            $codes[] = $code;

            $receiver = $step['receiver'] ?? [];
            $receiver = ($receiver['type'] ?? null) === 'user'
                ? ['type' => 'user', 'user_id' => (int) ($receiver['user_id'] ?? 0), 'fallback' => (string) ($receiver['fallback'] ?? '')]
                : ['type' => 'permission', 'permission' => (string) ($receiver['permission'] ?? '')];
            $outcomes = array_values(array_intersect(Definitions::OUTCOMES, ['approve', ...(array) ($step['outcomes'] ?? [])]));

            $out[] = [
                'code' => $code,
                'label' => $label,
                'receiver' => $receiver,
                'station' => filter_var($step['station'] ?? false, FILTER_VALIDATE_BOOL),
                'when' => (string) ($step['when'] ?? ''),
                'self' => (string) ($step['self'] ?? ''),
                'due_days' => is_numeric($step['due_days'] ?? null) ? $step['due_days'] + 0 : null,
                'outcomes' => $outcomes,
            ];
        }

        return $out;
    }

    /** 422 with the errors keyed by step (steps.0.label), or null when the steps may be saved. */
    private function check(string $process, array $steps): ?JsonResponse
    {
        $result = Rules::validateSetup($steps, $this->context($process));
        if ($result['errors'] === []) {
            return null;
        }
        $errors = [];
        foreach ($result['errors'] as $error) {
            $key = $error['step'] === null ? 'steps' : "steps.{$error['step']}.{$error['field']}";
            $errors[$key][] = $error['message'];
        }

        return response()->json(['message' => $result['errors'][0]['message'], 'errors' => $errors, 'warnings' => $result['warnings']], 422);
    }

    private function context(string $process): array
    {
        return [
            'required' => $this->required($process),
            'permissions' => Permissions::codes(),
            'users' => User::with('role')->get()->map(fn (User $user) => [...app(WorkflowService::class)->asRuleUser($user), 'active' => $user->active])->all(),
            'stations' => Permissions::stations(),
        ];
    }

    /** Form steps of this process: they record details the process needs, so they cannot be removed. */
    private function required(string $process): array
    {
        return array_values(array_intersect(Definitions::FORM_STEPS, array_column(config("workflows.processes.$process.steps"), 'code')));
    }

    private function draft(string $process): ?WorkflowVersion
    {
        return WorkflowVersion::where('process', $process)->where('status', WorkflowVersion::DRAFT)->first();
    }

    private function known(string $process): void
    {
        abort_unless(array_key_exists($process, Definitions::processes()), 404);
    }

    private function label(string $process): string
    {
        return config("workflows.processes.$process.label");
    }

    private function stepNames(array $steps): array
    {
        return array_map(fn (array $step) => $step['label'] ?? $step['code'], $steps);
    }

    private function refuse(string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => ['steps' => [$message]]], 422);
    }
}
