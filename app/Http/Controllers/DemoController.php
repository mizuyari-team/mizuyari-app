<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Services\LineNotifier;
use App\Services\PredictionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DemoController extends Controller
{
    public function __construct(
        private PredictionService $predictionService
    ) {}

    /**
     * デモ画面（S-10）を表示する
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $plant = $this->getOrCreateDemoPlant($user->id);

        $defaultPreset = $this->predictionService->getPreset('foliage');
        $autoAdjustment = $this->predictionService->calculateEnvironmentAdjustment('auto', 'standard');
        $initialSeason = 'spring_autumn';
        $adjustment = $this->predictionService->calculateEnvironmentAdjustment($initialSeason, 'standard');

        $logs = $plant->wateringLogs()->orderBy('watered_at')->get();
        $baseDate = Carbon::today();
        $nextPredictedDate = $this->predictionService->predictNextWateringDate(
            $logs->pluck('watered_at'),
            $defaultPreset['default_interval_days'],
            $adjustment['adjustment_days']
        );

        $initialInterval = max(1, $defaultPreset['default_interval_days'] + $adjustment['adjustment_days']);
        $nextPredictedDay = $nextPredictedDate
            ? (int) $baseDate->diffInDays($nextPredictedDate->copy()->startOfDay(), false)
            : $initialInterval;

        return view('demo.index', [
            'plant' => $plant,
            'presets' => PredictionService::PLANT_PRESETS,
            'initialPresetKey' => 'foliage',
            'initialSeason' => $initialSeason,
            'initialEnvironment' => 'standard',
            'resolvedAutoSeason' => $autoAdjustment['resolved_season'],
            'hasLineLinked' => ! empty($user->line_user_id),
            'initialLogCount' => $logs->count(),
            'initialTotalWaterMl' => (int) $logs->sum('amount_ml'),
            'initialNextPredictedDay' => $nextPredictedDay,
            'initialNextPredictedDate' => $nextPredictedDate?->format('Y/m/d'),
        ]);
    }

    /**
     * デモ用の水やり記録を保存し、次回予測日を更新する（F-15）
     * ※デモ内経過日数（基準日＋最大21日）で未来日付を保存する必要があるため、F-05の未来日バリデーションとは独立して保存する
     */
    public function water(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'demo_day' => ['required', 'numeric', 'min:0', 'max:21'],
            'amount_ml' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'preset' => ['nullable', 'string', Rule::in(array_keys(PredictionService::PLANT_PRESETS))],
            'season' => ['nullable', 'string', Rule::in(['auto', 'summer', 'spring_autumn', 'winter'])],
            'environment' => ['nullable', 'string', Rule::in(['standard', 'sunny_ac'])],
        ]);

        $user = $request->user();
        $plant = $this->getOrCreateDemoPlant($user->id);

        $preset = $this->predictionService->getPreset($validated['preset'] ?? 'foliage');
        $adjustment = $this->predictionService->calculateEnvironmentAdjustment(
            $validated['season'] ?? 'spring_autumn',
            $validated['environment'] ?? 'standard'
        );

        $demoDay = (float) $validated['demo_day'];
        $amountMl = (int) ($validated['amount_ml'] ?? $preset['recommended_water_ml']);

        $baseDate = Carbon::today();
        $wateredAt = $baseDate->copy()->addMinutes((int) round($demoDay * 24 * 60));

        $plant->wateringLogs()->create([
            'watered_at' => $wateredAt,
            'amount_ml' => $amountMl,
            'memo' => sprintf('デモ水やり（%.1f日目 / %s）', $demoDay, $preset['label']),
        ]);

        $logs = $plant->wateringLogs()->orderBy('watered_at')->get();
        $nextPredictedDate = $this->predictionService->predictNextWateringDate(
            $logs->pluck('watered_at'),
            $preset['default_interval_days'],
            $adjustment['adjustment_days']
        );

        $fallbackInterval = max(1, $preset['default_interval_days'] + $adjustment['adjustment_days']);
        $nextPredictedDay = $nextPredictedDate
            ? round($baseDate->floatDiffInDays($nextPredictedDate, false), 1)
            : $fallbackInterval;

        return response()->json([
            'status' => 'ok',
            'watered_count' => $logs->count(),
            'total_water_ml' => (int) $logs->sum('amount_ml'),
            'next_predicted_day' => $nextPredictedDay,
            'next_predicted_date' => $nextPredictedDate?->format('Y/m/d'),
            'adjustment_days' => $adjustment['adjustment_days'],
            'reasons' => $adjustment['reasons'],
            'recorded_at' => now('Asia/Tokyo')->format('H:i:s'),
        ]);
    }

    /**
     * デモ用の水やり履歴をリセットして初期状態に戻す
     */
    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'preset' => ['nullable', 'string', Rule::in(array_keys(PredictionService::PLANT_PRESETS))],
            'season' => ['nullable', 'string', Rule::in(['auto', 'summer', 'spring_autumn', 'winter'])],
            'environment' => ['nullable', 'string', Rule::in(['standard', 'sunny_ac'])],
        ]);

        $user = $request->user();
        $plant = $this->getOrCreateDemoPlant($user->id);

        $preset = $this->predictionService->getPreset($validated['preset'] ?? 'foliage');
        $adjustment = $this->predictionService->calculateEnvironmentAdjustment(
            $validated['season'] ?? 'spring_autumn',
            $validated['environment'] ?? 'standard'
        );

        $plant->wateringLogs()->delete();

        $initialInterval = max(1, $preset['default_interval_days'] + $adjustment['adjustment_days']);

        return response()->json([
            'status' => 'ok',
            'watered_count' => 0,
            'total_water_ml' => 0,
            'next_predicted_day' => $initialInterval,
            'next_predicted_date' => Carbon::today()->addDays($initialInterval)->format('Y/m/d'),
            'adjustment_days' => $adjustment['adjustment_days'],
            'reasons' => $adjustment['reasons'],
        ]);
    }

    /**
     * 渇き検知（水分30%未満）時のデモ通知エンドポイント（F-14）
     * LINE連携済みなら実際にLINEへプッシュ送信し、結果を画面の通知ログ用に返す
     */
    public function notify(Request $request, LineNotifier $line): JsonResponse
    {
        $validated = $request->validate([
            'demo_day' => ['required', 'numeric', 'min:0', 'max:21'],
            'moisture' => ['required', 'numeric', 'min:0', 'max:100'],
            'preset' => ['nullable', 'string', Rule::in(array_keys(PredictionService::PLANT_PRESETS))],
        ]);

        $user = $request->user();
        $plant = $this->getOrCreateDemoPlant($user->id);

        $sentAt = now('Asia/Tokyo')->format('H:i:s');
        $lineLinked = ! empty($user->line_user_id);
        $moisturePercent = (int) floor((float) $validated['moisture']);
        $targetName = isset($validated['preset'])
            ? $this->predictionService->getPreset($validated['preset'])['label']
            : $plant->name;

        $text = "【水やり記録デモ】{$targetName}の水分が{$moisturePercent}%に下がりました。水やりしてください。";
        $lineSent = $lineLinked && $line->push($user->line_user_id, $text);

        $result = match (true) {
            $lineSent => 'LINE送信完了',
            $lineLinked => 'LINE送信に失敗しました',
            default => 'LINE未連携のため画面のみ',
        };

        return response()->json([
            'status' => 'ok',
            'sent_at' => $sentAt,
            'line_linked' => $lineLinked,
            'line_sent' => $lineSent,
            'message' => "【渇き検知】{$targetName}の水分が{$moisturePercent}%に低下しました（{$result}）",
        ]);
    }

    /**
     * ログインユーザー専用のデモ植物（is_demo = true）を取得または作成する
     */
    private function getOrCreateDemoPlant(int $userId): Plant
    {
        return Plant::firstOrCreate(
            [
                'user_id' => $userId,
                'is_demo' => true,
            ],
            [
                'name' => 'デモ用ポトス（仮想植木鉢）',
                'species' => 'ポトス',
                'location' => '発表会場・研究室',
                'pot_size' => '中',
                'daily_base_ml' => 100,
                'default_interval_days' => 5,
            ]
        );
    }
}
