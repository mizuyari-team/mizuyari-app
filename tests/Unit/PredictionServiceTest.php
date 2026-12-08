<?php

namespace Tests\Unit;

use App\Services\PredictionService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class PredictionServiceTest extends TestCase
{
    private PredictionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PredictionService;
    }

    /**
     * 直近5回の水やり間隔（平均4日）から正確に次回予測日が計算されるか
     */
    public function test_predicts_next_watering_date_correctly_with_five_intervals(): void
    {
        $logs = [
            '2026-10-01',
            '2026-10-04',
            '2026-10-08',
            '2026-10-11',
            '2026-10-16',
            '2026-10-21',
        ];

        $nextDate = $this->service->predictNextWateringDate($logs);

        $this->assertEquals('2026-10-25', $nextDate?->format('Y-m-d'));
    }

    /**
     * 7件以上の記録があってもキーが振り直されてエラーにならず正常計算されるか
     */
    public function test_handles_more_than_six_logs_without_index_error(): void
    {
        $logs = [
            '2026-10-01',
            '2026-10-03',
            '2026-10-05',
            '2026-10-07',
            '2026-10-09',
            '2026-10-11',
            '2026-10-13',
            '2026-10-15', // 直近6件は 10/05 〜 10/15（間隔はすべて2日）
        ];

        $nextDate = $this->service->predictNextWateringDate($logs);

        $this->assertEquals('2026-10-17', $nextDate?->format('Y-m-d'));
    }

    /**
     * 記録が0件の場合は null が返るか
     */
    public function test_returns_null_when_logs_are_empty(): void
    {
        $this->assertNull($this->service->predictNextWateringDate([]));
    }

    /**
     * 記録が3件未満（1〜2件）の場合は既定間隔が使用されるか
     */
    public function test_uses_default_interval_when_logs_are_less_than_three(): void
    {
        $logs = ['2026-10-01', '2026-10-05'];

        // 既定値 5日 を指定
        $nextDate = $this->service->predictNextWateringDate($logs, 5);

        // 10/05 + 5日 = 10/10
        $this->assertEquals('2026-10-10', $nextDate?->format('Y-m-d'));
    }

    /**
     * 植物プリセットの取得と不正キー時の標準フォールバックを検証する
     */
    public function test_returns_plant_presets_with_fallback(): void
    {
        $succulent = $this->service->getPreset('succulent');
        $this->assertSame('多肉・サボテン', $succulent['label']);
        $this->assertSame(5, $succulent['decay_rate_per_day']);
        $this->assertSame(50, $succulent['daily_base_ml']);
        $this->assertSame(12, $succulent['default_interval_days']);

        $fallback = $this->service->getPreset('unknown_key');
        $this->assertSame('foliage', $fallback['key']);
    }

    /**
     * 季節・室内環境による補正日数と理由バッジ、予測日への反映を検証する
     */
    public function test_calculates_environment_adjustment_and_applies_to_prediction(): void
    {
        // 冬場（+2日）＋ 標準環境（±0日）＝ +2日補正
        $winter = $this->service->calculateEnvironmentAdjustment('winter', 'standard');
        $this->assertSame(2, $winter['adjustment_days']);
        $this->assertContains('冬場のため +2日補正', $winter['reasons']);

        // 夏場（-1日）＋ 日当たり・エアコン強め（-1日）＝ -2日補正
        $summerSunny = $this->service->calculateEnvironmentAdjustment('summer', 'sunny_ac');
        $this->assertSame(-2, $summerSunny['adjustment_days']);
        $this->assertContains('夏場のため -1日補正', $summerSunny['reasons']);
        $this->assertContains('日当たり・エアコン強めのため -1日補正', $summerSunny['reasons']);

        // 基準日から自動季節判定（12月 → winter）
        $autoDec = $this->service->calculateEnvironmentAdjustment('auto', 'standard', Carbon::parse('2026-12-08'));
        $this->assertSame('winter', $autoDec['resolved_season']);
        $this->assertSame(2, $autoDec['adjustment_days']);

        // 予測日計算へ補正日数が反映されるか（既定5日 + 冬補正2日 = 7日後）
        $nextDate = $this->service->predictNextWateringDate(['2026-12-01'], 5, $winter['adjustment_days']);
        $this->assertEquals('2026-12-08', $nextDate?->format('Y-m-d'));
    }
}
