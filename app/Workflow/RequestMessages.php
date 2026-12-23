<?php

namespace App\Workflow;

/** The toast after raising or acting on a request (same wording as messageFor() in demo-workflow.js). */
class RequestMessages
{
    public static function raised(array $summary): string
    {
        return match ($summary['status']) {
            'approved' => "Done: {$summary['summary']} ({$summary['ref_no']}).",
            'pending' => "{$summary['ref_no']} sent. ".self::waiting($summary),
            default => "{$summary['ref_no']}: {$summary['status']}.",
        };
    }

    public static function acted(array $summary, string $decision): string
    {
        return match (true) {
            $summary['status'] === 'approved' => "{$summary['ref_no']} approved and applied.",
            $decision === 'approve' => "{$summary['ref_no']} moved on. ".self::waiting($summary),
            $decision === 'return' => "{$summary['ref_no']} returned to {$summary['requester']['name']}.",
            $decision === 'reject' => "{$summary['ref_no']} rejected.",
            $decision === 'cancel' => "{$summary['ref_no']} cancelled.",
            $decision === 'resubmit' => $summary['status'] === 'pending' ? "{$summary['ref_no']} resubmitted. ".self::waiting($summary) : "{$summary['ref_no']} resubmitted.",
            default => "{$summary['ref_no']} saved.",
        };
    }

    public static function waiting(array $summary): string
    {
        $names = $summary['waiting_for'];
        $who = match (count($names)) {
            0 => 'nobody yet (give someone this permission on Team & roles)',
            1 => $names[0],
            2 => "{$names[0]} or {$names[1]}",
            default => "{$names[0]}, {$names[1]} or ".(count($names) - 2).' more',
        };

        return "Waiting for {$summary['current_step_label']}: {$who}.";
    }
}
