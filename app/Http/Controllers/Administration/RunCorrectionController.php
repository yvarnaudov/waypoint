<?php

namespace App\Http\Controllers\Administration;

use App\Actions\RaceControl\AddManualScan;
use App\Actions\RaceControl\DisqualifyRun;
use App\Actions\RaceControl\FinishRun;
use App\Actions\RaceControl\ReinstateRun;
use App\Actions\RaceControl\RemoveScan;
use App\Actions\RaceControl\ResetDevice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\AddManualScanRequest;
use App\Http\Requests\Administration\DisqualifyRunRequest;
use App\Http\Requests\Administration\FinishRunRequest;
use App\Http\Requests\Administration\ReinstateRunRequest;
use App\Http\Requests\Administration\RemoveScanRequest;
use App\Http\Requests\Administration\ResetDeviceRequest;
use App\Models\Checkpoint;
use App\Models\Run;
use App\Models\Scan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class RunCorrectionController extends Controller
{
    public function addScan(AddManualScanRequest $request, Run $run, AddManualScan $add): JsonResponse|RedirectResponse
    {
        $add(
            $request->user(),
            $run,
            Checkpoint::findOrFail($request->validated('checkpoint_id')),
            $request->validated('note'),
            $request->validated('scanned_at') ? Carbon::parse($request->validated('scanned_at')) : null,
        );

        return $this->done($request);
    }

    public function removeScan(RemoveScanRequest $request, Run $run, Scan $scan, RemoveScan $remove): JsonResponse|RedirectResponse
    {
        $remove($request->user(), $run, $scan, $request->validated('note'));

        return $this->done($request);
    }

    public function finish(FinishRunRequest $request, Run $run, FinishRun $finish): JsonResponse|RedirectResponse
    {
        $finish($request->user(), $run, $request->validated('note'));

        return $this->done($request);
    }

    public function disqualify(DisqualifyRunRequest $request, Run $run, DisqualifyRun $disqualify): JsonResponse|RedirectResponse
    {
        $disqualify($request->user(), $run, $request->validated('reason'));

        return $this->done($request);
    }

    public function reinstate(ReinstateRunRequest $request, Run $run, ReinstateRun $reinstate): JsonResponse|RedirectResponse
    {
        $reinstate($request->user(), $run, $request->validated('note'));

        return $this->done($request);
    }

    public function resetDevice(ResetDeviceRequest $request, Run $run, ResetDevice $reset): JsonResponse|RedirectResponse
    {
        $reset($request->user(), $run, $request->validated('note'));

        return $this->done($request);
    }

    private function done($request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
