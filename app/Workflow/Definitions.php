<?php

namespace App\Workflow;

use App\Models\WorkflowVersion;

/**
 * Where a process's steps come from. Labels, reference prefixes, who may raise and the subject stay in
 * config/workflows.json; the steps live in workflow_versions (edited in workflow setup). When a process
 * has no published version yet, version 1 is made from the config's seed steps.
 */
class Definitions
{
    public const DEFAULT_DUE_DAYS = 2;

    public const OUTCOMES = ['approve', 'return', 'reject'];

    /** Steps whose decision panel collects extra fields; the effects read them by these codes. */
    public const FORM_STEPS = ['assess', 'inspect', 'complete'];

    public static function processes(): array
    {
        return config('workflows.processes');
    }

    public static function published(string $process): WorkflowVersion
    {
        $version = WorkflowVersion::where('process', $process)->where('status', WorkflowVersion::PUBLISHED)->first();
        if ($version) {
            return $version;
        }

        return WorkflowVersion::create([
            'process' => $process,
            'version' => 1,
            'steps' => array_map([self::class, 'normaliseStep'], config("workflows.processes.$process.steps")),
            'status' => WorkflowVersion::PUBLISHED,
            'note' => 'Starting setup',
            'published_at' => now(),
        ]);
    }

    /** Config meta of the process with the steps of the given (or published) version. */
    public static function process(string $process, ?WorkflowVersion $version = null): array
    {
        $version ??= self::published($process);

        return [...config("workflows.processes.$process"), 'steps' => array_map([self::class, 'normaliseStep'], $version->steps)];
    }

    /** Fill the fields a seed step leaves out, so every reader sees one shape. */
    public static function normaliseStep(array $step): array
    {
        $step['receiver'] ??= ['type' => 'permission', 'permission' => $step['permission'] ?? null];
        $step['due_days'] = (int) ($step['due_days'] ?? self::DEFAULT_DUE_DAYS);
        $step['outcomes'] = array_values(array_unique(['approve', ...($step['outcomes'] ?? self::OUTCOMES)]));
        $step['station'] = (bool) ($step['station'] ?? false);
        $step['when'] ??= 'always';
        $step['self'] ??= 'never';
        if (in_array($step['code'], self::FORM_STEPS, true)) {
            $step['form'] = $step['code'];
        }

        return $step;
    }
}
