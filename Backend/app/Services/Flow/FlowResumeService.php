<?php
declare(strict_types=1);

namespace App\Services\Flow;

use App\Models\Flow\FlowExecution;
use App\Services\Flow\DTOs\UserInput;
use Illuminate\Support\Facades\Log;

class FlowResumeService
{
    public function __construct(private FlowExecutor $executor) {}

    /**
     * Reanuda todas las ejecuciones pausadas cuyo paused_until ya venció.
     * Devuelve el número de ejecuciones reanudadas.
     */
    public function resumeDueExecutions(): int
    {
        $now = now();
        $due = FlowExecution::query()
            ->where('status', FlowExecution::STATUS_PAUSED)
            ->whereNotNull('paused_until')
            ->where('paused_until', '<=', $now)
            ->get();

        $resumed = 0;
        foreach ($due as $execution) {
            try {
                $execution->status = FlowExecution::STATUS_ACTIVE;
                $execution->paused_until = null;
                $execution->save();

                $syntheticInput = new UserInput(kind: UserInput::KIND_UNKNOWN, raw: ['source' => 'resume_service']);
                $this->executor->continueWith($execution, $syntheticInput);
                $resumed++;
            } catch (\Throwable $e) {
                Log::error('FlowResumeService failed for execution ' . $execution->id, [
                    'error' => $e->getMessage(),
                ]);
            }
        }
        return $resumed;
    }
}
