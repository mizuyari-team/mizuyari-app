<?php

namespace Tests\Feature;

use App\Models\Plant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DemoControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_screen_creates_demo_plant_and_excludes_it_from_dashboard_and_summary(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('demo.index'));

        $response->assertOk();
        $response->assertSee('発表用シミュレーション（デモ画面）');
        $response->assertSee('デモ用ポトス（仮想植木鉢）');

        $this->assertDatabaseHas('plants', [
            'user_id' => $user->id,
            'is_demo' => true,
        ]);

        // 植物一覧・集計画面にデモ植物が混ざらないこと
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('デモ用ポトス（仮想植木鉢）');

        $this->actingAs($user)
            ->get(route('summary.index'))
            ->assertOk()
            ->assertDontSee('デモ用ポトス（仮想植木鉢）');
    }

    public function test_demo_water_records_log_and_updates_next_predicted_day(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('demo.index'));

        $demoPlant = Plant::where('user_id', $user->id)->where('is_demo', true)->orderBy('id')->firstOrFail();

        // 1回目：6日目に水やり（記録3件未満なので既定間隔5日 → 11日目予測）
        $res1 = $this->actingAs($user)->postJson(route('demo.water'), [
            'demo_day' => 6,
            'amount_ml' => 250,
        ]);
        $res1->assertOk()
            ->assertJson([
                'status' => 'ok',
                'watered_count' => 1,
                'total_water_ml' => 250,
                'next_predicted_day' => 11,
            ]);

        // 2回目：11日目に水やり（既定間隔5日 → 16日目予測）
        $this->actingAs($user)->postJson(route('demo.water'), [
            'demo_day' => 11,
            'amount_ml' => 250,
        ])->assertOk();

        // 3回目：17日目に水やり（間隔5日と6日の平均5.5→6日 → 23日目予測）
        $res3 = $this->actingAs($user)->postJson(route('demo.water'), [
            'demo_day' => 17,
            'amount_ml' => 250,
        ]);
        $res3->assertOk()
            ->assertJson([
                'status' => 'ok',
                'watered_count' => 3,
                'total_water_ml' => 750,
                'next_predicted_day' => 23,
            ]);

        $this->assertSame(3, $demoPlant->wateringLogs()->count());
    }

    public function test_demo_notify_and_reset_work_properly(): void
    {
        config(['services.line.token' => 'test-token']);
        Http::fake([
            'api.line.me/*' => Http::response([], 200),
        ]);

        $user = User::factory()->create(['line_user_id' => 'U1234567890']);
        $this->actingAs($user)->get(route('demo.index'));

        // 渇き検知通知：LINE連携済みなので実際に送信される
        $notifyRes = $this->actingAs($user)->postJson(route('demo.notify'), [
            'demo_day' => 5.1,
            'moisture' => 28,
        ]);
        $notifyRes->assertOk()
            ->assertJson([
                'status' => 'ok',
                'line_linked' => true,
                'line_sent' => true,
                'message' => '【渇き検知】デモ用ポトス（仮想植木鉢）の水分が28%に低下しました（LINE送信完了）',
            ]);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.line.me/v2/bot/message/push'
                && $request['to'] === 'U1234567890'
                && str_contains($request['messages'][0]['text'], '水分が28%');
        });

        // 水やり後にリセットを実行すると記録が0件に戻る
        $this->actingAs($user)->postJson(route('demo.water'), ['demo_day' => 6]);
        $resetRes = $this->actingAs($user)->postJson(route('demo.reset'));

        $resetRes->assertOk()
            ->assertJson([
                'status' => 'ok',
                'watered_count' => 0,
                'total_water_ml' => 0,
                'next_predicted_day' => 5,
            ]);

        $demoPlant = Plant::where('user_id', $user->id)->where('is_demo', true)->orderBy('id')->firstOrFail();
        $this->assertSame(0, $demoPlant->wateringLogs()->count());
    }

    public function test_demo_notify_without_line_does_not_send(): void
    {
        Http::fake();

        $user = User::factory()->create(['line_user_id' => null]);
        $this->actingAs($user)->get(route('demo.index'));

        $this->actingAs($user)->postJson(route('demo.notify'), [
            'demo_day' => 5.1,
            'moisture' => 28,
        ])->assertOk()
            ->assertJson([
                'line_linked' => false,
                'line_sent' => false,
                'message' => '【渇き検知】デモ用ポトス（仮想植木鉢）の水分が28%に低下しました（LINE未連携のため画面のみ）',
            ]);

        Http::assertNothingSent();
    }

    public function test_demo_water_and_reset_apply_plant_preset_and_environment_adjustment(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('demo.index'));

        // 多肉・サボテン（既定12日）＋ 冬場（+2日）＝ 14日後に予測（2日目水やり → 16日目）
        $waterRes = $this->actingAs($user)->postJson(route('demo.water'), [
            'demo_day' => 2,
            'preset' => 'succulent',
            'season' => 'winter',
            'environment' => 'standard',
        ]);

        $waterRes->assertOk()
            ->assertJson([
                'status' => 'ok',
                'watered_count' => 1,
                'total_water_ml' => 150,
                'next_predicted_day' => 16,
                'adjustment_days' => 2,
                'reasons' => ['冬場のため +2日補正'],
            ]);

        // ハーブ・草花（既定3日）＋ 夏場（-1日）＋ 日当たり・エアコン（-1日）＝ 1日後（下限1日）
        $resetRes = $this->actingAs($user)->postJson(route('demo.reset'), [
            'preset' => 'herb',
            'season' => 'summer',
            'environment' => 'sunny_ac',
        ]);

        $resetRes->assertOk()
            ->assertJson([
                'status' => 'ok',
                'next_predicted_day' => 1,
                'adjustment_days' => -2,
                'reasons' => [
                    '夏場のため -1日補正',
                    '日当たり・エアコン強めのため -1日補正',
                ],
            ]);
    }

    public function test_demo_notify_uses_server_preset_label_and_rejects_arbitrary_preset(): void
    {
        config(['services.line.token' => 'test-token']);
        Http::fake([
            'api.line.me/*' => Http::response([], 200),
        ]);

        $user = User::factory()->create(['line_user_id' => 'U1234567890']);
        $this->actingAs($user)->get(route('demo.index'));

        // 有効な preset キーを送るとサーバー側の getPreset()['label'] が使われる
        $this->actingAs($user)->postJson(route('demo.notify'), [
            'demo_day' => 8.0,
            'moisture' => 25,
            'preset' => 'succulent',
        ])->assertOk()
            ->assertJson([
                'line_sent' => true,
                'message' => '【渇き検知】多肉・サボテンの水分が25%に低下しました（LINE送信完了）',
            ]);

        // 自由入力の文字列はバリデーションエラー（422）で弾かれる
        $this->actingAs($user)->postJson(route('demo.notify'), [
            'demo_day' => 8.0,
            'moisture' => 25,
            'preset' => '任意の悪意あるテキスト',
        ])->assertStatus(422);
    }

    public function test_demo_screen_creates_three_pots_once(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('demo.index'))->assertOk();
        $this->actingAs($user)->get(route('demo.index'))->assertOk();

        $plants = Plant::where('user_id', $user->id)->where('is_demo', true)->orderBy('id')->get();
        $this->assertCount(config('demo.pot_count'), $plants);
        $this->assertSame('デモ用ポトス（仮想植木鉢）', $plants[0]->name);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('デモ用ハーブ')
            ->assertDontSee('デモ用サボテン');
    }

    public function test_demo_water_records_log_per_pot(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('demo.index'));
        $plants = Plant::where('user_id', $user->id)->where('is_demo', true)->orderBy('id')->get();

        // 鉢1（観葉・既定5日）：6日目に水やり → 11日目予測
        $this->actingAs($user)->postJson(route('demo.water'), ['pot' => 1, 'demo_day' => 6, 'preset' => 'foliage'])
            ->assertOk()
            ->assertJson(['pot' => 1, 'watered_count' => 1, 'total_water_ml' => 250, 'next_predicted_day' => 11]);

        // 鉢3（多肉・既定12日）：6日目に水やり → 18日目予測
        $this->actingAs($user)->postJson(route('demo.water'), ['pot' => 3, 'demo_day' => 6, 'preset' => 'succulent'])
            ->assertOk()
            ->assertJson(['pot' => 3, 'watered_count' => 1, 'total_water_ml' => 150, 'next_predicted_day' => 18]);

        $this->assertSame(1, $plants[0]->wateringLogs()->count());
        $this->assertSame(0, $plants[1]->wateringLogs()->count());
        $this->assertSame(1, $plants[2]->wateringLogs()->count());
    }

    public function test_demo_reset_clears_only_the_given_pot(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('demo.index'));
        $this->actingAs($user)->postJson(route('demo.water'), ['pot' => 1, 'demo_day' => 2])->assertOk();
        $this->actingAs($user)->postJson(route('demo.water'), ['pot' => 2, 'demo_day' => 2])->assertOk();

        $this->actingAs($user)->postJson(route('demo.reset'), ['pot' => 2, 'preset' => 'herb'])
            ->assertOk()
            ->assertJson(['pot' => 2, 'watered_count' => 0, 'next_predicted_day' => 3]);

        $plants = Plant::where('user_id', $user->id)->where('is_demo', true)->orderBy('id')->get();
        $this->assertSame(1, $plants[0]->wateringLogs()->count());
        $this->assertSame(0, $plants[1]->wateringLogs()->count());
    }

    public function test_demo_notify_includes_pot_number_and_rejects_invalid_pot(): void
    {
        config(['services.line.token' => 'test-token']);
        Http::fake(['api.line.me/*' => Http::response([], 200)]);

        $user = User::factory()->create(['line_user_id' => 'U1234567890']);
        $this->actingAs($user)->get(route('demo.index'));

        $this->actingAs($user)->postJson(route('demo.notify'), [
            'pot' => 2,
            'demo_day' => 3.0,
            'moisture' => 29,
            'preset' => 'herb',
        ])->assertOk()
            ->assertJson([
                'pot' => 2,
                'message' => '【渇き検知】ハーブ・草花（デモ鉢2）の水分が29%に低下しました（LINE送信完了）',
            ]);

        $this->actingAs($user)->postJson(route('demo.water'), ['pot' => 99, 'demo_day' => 1])
            ->assertStatus(422);
    }
}
