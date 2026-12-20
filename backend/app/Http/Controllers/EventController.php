<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventController extends Controller
{
    /** Check revisions when the proxy cannot stream events. */
    public function updates(): JsonResponse
    {
        return response()->json([
            'revision' => RecordActivity::catalogRevision(),
            'activity' => (int) DB::table('activity_logs')->max('id'),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Use default events for the catalog and activity events for private views.
     *
     * @response \Illuminate\Http\Response<string, 200, array{'Content-Type': 'text/event-stream'}>
     */
    public function __invoke(): StreamedResponse
    {
        return response()->stream(function () {
            $activity = $revision = null;
            echo "retry: 1000\n\n";
            for ($i = 0; $i < 40 && ! connection_aborted(); $i++) {
                $latest = (int) DB::table('activity_logs')->max('id');
                if ($latest !== $activity) {
                    $activity = $latest;
                    $current = RecordActivity::catalogRevision();
                    if ($current !== $revision) {
                        $revision = $current;
                        echo "id: $revision\ndata: $revision\n\n";
                    }
                    echo "event: activity\ndata: $activity\n\n";
                } elseif ($i % 10 === 0) {
                    echo ": keep-alive\n\n";
                }
                if (ob_get_level()) {
                    ob_flush();
                }
                flush();
                usleep(500000);
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-store', 'X-Accel-Buffering' => 'no']);
    }
}
