<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class PredictionService
{
    /**
     * 植物の種類別プリセット定義
     */
    public const PLANT_PRESETS = [
        'foliage' => [
            'key' => 'foliage',
            'label' => '観葉植物（標準）',
            'species' => 'ポトス・観葉植物',
            'description' => 'バランス良く育つ標準タイプ',
            'decay_rate_per_day' => 14,
            'daily_base_ml' => 100,
            'recommended_water_ml' => 250,
            'default_interval_days' => 5,
        ],
        'succulent' => [
            'key' => 'succulent',
            'label' => '多肉・サボテン',
            'species' => '多肉植物・サボテン',
            'description' => '乾燥に強く、水やり控えめ',
            'decay_rate_per_day' => 5,
            'daily_base_ml' => 50,
            'recommended_water_ml' => 150,
            'default_interval_days' => 12,
        ],
        'herb' => [
            'key' => 'herb',
            'label' => 'ハーブ・草花',
            'species' => 'バジル・草花',
            'description' => '水を好み、乾きやすいタイプ',
            'decay_rate_per_day' => 22,
            'daily_base_ml' => 150,
            'recommended_water_ml' => 300,
            'default_interval_days' => 3,
        ],
    ];

    /**
     * プリセットキーから設定を取得（不正なキーは標準にフォールバック）
     */
    public function getPreset(?string $presetKey): array
    {
        return self::PLANT_PRESETS[$presetKey ?? 'foliage'] ?? self::PLANT_PRESETS['foliage'];
    }

    /**
     * 季節と室内環境に応じた補正日数・理由バッジを計算する
     *
     * @param  string  $season  'auto' | 'summer' | 'spring_autumn' | 'winter'
     * @param  string  $environment  'standard' | 'sunny_ac'
     * @param  Carbon|null  $referenceDate  自動季節判定の基準日（省略時は今日）
     * @return array{adjustment_days: int, resolved_season: string, reasons: array<int, string>}
     */
    public function calculateEnvironmentAdjustment(
        string $season = 'auto',
        string $environment = 'standard',
        ?Carbon $referenceDate = null
    ): array {
        $date = $referenceDate ?? Carbon::today();
        $resolvedSeason = $season === 'auto' ? $this->detectSeason($date) : $season;

        $adjustmentDays = 0;
        $reasons = [];

        switch ($resolvedSeason) {
            case 'summer':
                $adjustmentDays -= 1;
                $reasons[] = '夏場のため -1日補正';
                break;
            case 'winter':
                $adjustmentDays += 2;
                $reasons[] = '冬場のため +2日補正';
                break;
            default:
                $reasons[] = '春・秋（標準気候）±0日';
                break;
        }

        if ($environment === 'sunny_ac') {
            $adjustmentDays -= 1;
            $reasons[] = '日当たり・エアコン強めのため -1日補正';
        }

        return [
            'adjustment_days' => $adjustmentDays,
            'resolved_season' => $resolvedSeason,
            'reasons' => $reasons,
        ];
    }

    /**
     * 月から季節を自動判定する
     */
    public function detectSeason(Carbon $date): string
    {
        return match ($date->month) {
            6, 7, 8 => 'summer',
            12, 1, 2 => 'winter',
            default => 'spring_autumn',
        };
    }

    /**
     * 水やり履歴から次回予測日を計算する
     *
     * @param  Collection|array  $waterLogs  水やり履歴の日付
     * @param  int  $defaultIntervalDays  記録不足時の既定間隔（日数）
     * @param  int  $adjustmentDays  季節・環境による補正日数
     */
    public function predictNextWateringDate($waterLogs, int $defaultIntervalDays = 7, int $adjustmentDays = 0): ?Carbon
    {
        $logs = collect($waterLogs)->map(fn ($date) => Carbon::parse($date))->sort()->values();

        // 0件の場合は予測不可
        if ($logs->isEmpty()) {
            return null;
        }

        $lastWateringDate = $logs->last();

        // 記録が3件未満（1件または2件）の場合は既定間隔を使用
        if ($logs->count() < 3) {
            $interval = max(1, $defaultIntervalDays + $adjustmentDays);

            return $lastWateringDate->copy()->addDays($interval);
        }

        // 直近最大6件の記録を抽出し、キーを振り直す
        $recentLogs = $logs->take(-6)->values();
        $intervals = [];

        for ($i = 0; $i < $recentLogs->count() - 1; $i++) {
            $intervals[] = $recentLogs[$i]->diffInDays($recentLogs[$i + 1]);
        }

        $averageInterval = (int) round(array_sum($intervals) / count($intervals));
        $adjustedInterval = max(1, $averageInterval + $adjustmentDays);

        return $lastWateringDate->copy()->addDays($adjustedInterval);
    }
}
