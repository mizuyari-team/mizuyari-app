<x-app-layout plant-theme>
    <div
        lang="ja"
        x-data="demoSimulation({
            waterUrl: '{{ route('demo.water') }}',
            resetUrl: '{{ route('demo.reset') }}',
            notifyUrl: '{{ route('demo.notify') }}',
            csrfToken: '{{ csrf_token() }}',
            presets: @js($presets),
            initialPresetKey: @js($initialPresetKey),
            initialSeason: @js($initialSeason),
            initialEnvironment: @js($initialEnvironment),
            resolvedAutoSeason: @js($resolvedAutoSeason),
            initialLogCount: {{ $initialLogCount }},
            initialTotalWaterMl: {{ $initialTotalWaterMl }},
            initialNextPredictedDay: {{ $initialNextPredictedDay }},
            initialNextPredictedDate: @js($initialNextPredictedDate),
            hasLineLinked: {{ $hasLineLinked ? 'true' : 'false' }},
        })"
    >
        <section aria-labelledby="demo-heading" class="mx-auto grid max-w-5xl gap-6 px-4 pb-12 pt-6 sm:gap-8 sm:px-6 sm:pt-9">
            <header class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <div>
                    <h1 id="demo-heading" class="text-2xl font-bold tracking-tight sm:text-3xl">
                        発表用シミュレーション（デモ画面）
                    </h1>
                    <p class="mt-1 text-sm text-[color:var(--plant-muted)]">
                        3週間（21日間）の乾燥・通知検知・水やり予測のサイクルを約1分で再現します
                    </p>
                </div>
                <span class="plant-paper inline-flex items-center rounded-full border border-[color:var(--plant-line)] px-3 py-1.5 text-xs font-semibold">
                    対象：{{ $plant->name }}（デモ専用）
                </span>
            </header>

            {{-- 植物タイププリセット & 季節・室内環境設定 --}}
            <section aria-labelledby="demo-preset-heading" class="plant-paper grid gap-5 rounded-xl border border-[color:var(--plant-line)] p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 id="demo-preset-heading" class="text-base font-bold">
                            植物タイプ・育成環境プリセット
                        </h2>
                        <p class="mt-0.5 text-xs text-[color:var(--plant-muted)]">
                            植物の種類や季節・室内環境を切り替えると、乾燥スピードと次回水やり予測日が自動補正されます
                        </p>
                    </div>
                    <span
                        x-show="isRunning"
                        class="rounded-full border border-[color:var(--plant-line)] px-3 py-1 text-xs font-semibold"
                        style="background-color: var(--plant-soft); color: var(--plant-overdue-text, var(--plant-danger));"
                    >
                        ※シミュレーション停止中に変更できます
                    </span>
                </div>

                {{-- 植物プリセット3択カード --}}
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <template x-for="preset in Object.values(presets)" :key="preset.key">
                        <button
                            type="button"
                            @click="selectPreset(preset.key)"
                            :disabled="isRunning"
                            class="flex flex-col items-start rounded-xl border p-3.5 text-left transition disabled:opacity-60"
                            :style="selectedPresetKey === preset.key
                                ? 'border-color: var(--plant-action); background-color: var(--plant-soft); box-shadow: 0 0 0 1px var(--plant-action);'
                                : 'border-color: var(--plant-line);'"
                        >
                            <div class="flex w-full items-center justify-between gap-2">
                                <span class="text-sm font-bold" x-text="preset.label"></span>
                                <span
                                    x-show="selectedPresetKey === preset.key"
                                    class="rounded-full px-2 py-0.5 text-[11px] font-bold"
                                    style="background-color: var(--plant-action); color: var(--plant-action-ink);"
                                >
                                    選択中
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-[color:var(--plant-muted)]" x-text="preset.description"></p>
                            <div class="mt-2.5 flex flex-wrap gap-1.5 text-[11px] font-medium">
                                <span class="rounded-md border border-[color:var(--plant-line)] px-2 py-0.5">
                                    乾燥 <span x-text="preset.decay_rate_per_day"></span>%/日
                                </span>
                                <span class="rounded-md border border-[color:var(--plant-line)] px-2 py-0.5">
                                    1回 <span x-text="preset.recommended_water_ml"></span>ml
                                </span>
                                <span class="rounded-md border border-[color:var(--plant-line)] px-2 py-0.5">
                                    基準 <span x-text="preset.default_interval_days"></span>日間隔
                                </span>
                            </div>
                        </button>
                    </template>
                </div>

                {{-- 季節・室内環境セレクタ & 補正理由バッジ --}}
                <div class="grid grid-cols-1 gap-4 border-t border-[color:var(--plant-line)] pt-4 sm:grid-cols-2">
                    <div>
                        <label for="demo-season-select" class="mb-1 block text-xs font-medium text-[color:var(--plant-muted)]">
                            季節設定（蒸発・乾燥スピード補正）
                        </label>
                        <select
                            id="demo-season-select"
                            x-model="selectedSeason"
                            @change="onConditionChanged()"
                            :disabled="isRunning"
                            class="w-full rounded-lg border border-[color:var(--plant-field-line)] px-3 py-2 text-sm"
                            style="background-color: var(--plant-paper); color: var(--plant-ink);"
                        >
                            <option value="auto" x-text="`自動判定（現在：${seasonLabel(resolvedAutoSeason)}）`"></option>
                            <option value="summer">夏（気温が高く乾きやすい：-1日）</option>
                            <option value="spring_autumn">春・秋（標準気候：±0日）</option>
                            <option value="winter">冬（蒸発が緩やか：+2日）</option>
                        </select>
                    </div>

                    <div>
                        <label for="demo-environment-select" class="mb-1 block text-xs font-medium text-[color:var(--plant-muted)]">
                            室内環境（日照・空調補正）
                        </label>
                        <select
                            id="demo-environment-select"
                            x-model="selectedEnvironment"
                            @change="onConditionChanged()"
                            :disabled="isRunning"
                            class="w-full rounded-lg border border-[color:var(--plant-field-line)] px-3 py-2 text-sm"
                            style="background-color: var(--plant-paper); color: var(--plant-ink);"
                        >
                            <option value="standard">標準の室内（±0日）</option>
                            <option value="sunny_ac">日当たり良好・エアコン強め（-1日）</option>
                        </select>
                    </div>
                </div>
            </section>

            {{-- 21日目終了時の節水比較バナー --}}
            <section
                x-show="isFinished"
                x-cloak
                aria-labelledby="demo-result-heading"
                class="plant-paper grid gap-4 rounded-xl border-2 p-5 sm:p-6"
                style="border-color: var(--plant-action);"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="demo-result-heading" class="text-base font-bold sm:text-lg">
                        21日間のシミュレーション完了（定時灌水との比較）
                    </h2>
                    <span class="text-xs text-[color:var(--plant-muted)]" x-text="`※${currentPreset.label}の設定値（1回${recommendedWaterMl}ml / 基準${dailyBaseMl}ml・日）による計算例`"></span>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
                    <div class="plant-paper rounded-xl border border-[color:var(--plant-line)] p-4">
                        <p class="text-xs text-[color:var(--plant-muted)]">定時灌水の想定給水量（21日分）</p>
                        <p class="mt-1.5 text-2xl font-bold">
                            <span x-text="scheduledTotalMl.toLocaleString()"></span> <span class="text-xs font-normal">ml</span>
                        </p>
                        <p class="mt-1 text-xs text-[color:var(--plant-muted)]" x-text="`${dailyBaseMl}ml/日 × 21日`"></p>
                    </div>
                    <div class="plant-paper rounded-xl border border-[color:var(--plant-line)] p-4">
                        <p class="text-xs text-[color:var(--plant-muted)]">デモでの実際の給水量（<span x-text="wateredCount"></span>回）</p>
                        <p class="mt-1.5 text-2xl font-bold">
                            <span x-text="totalWaterMl.toLocaleString()"></span> <span class="text-xs font-normal">ml</span>
                        </p>
                        <p class="mt-1 text-xs text-[color:var(--plant-muted)]" x-text="`${recommendedWaterMl}ml × ${wateredCount}回`"></p>
                    </div>
                    <div class="plant-paper rounded-xl border border-[color:var(--plant-line)] p-4">
                        <p class="text-xs text-[color:var(--plant-muted)]">節水量（削減できた水）</p>
                        <p class="mt-1.5 text-2xl font-bold text-[color:var(--plant-action)]">
                            <span x-text="savedWaterMl.toLocaleString()"></span> <span class="text-xs font-normal">ml</span>
                        </p>
                        <p class="mt-1 text-xs font-semibold text-[color:var(--plant-action)]">
                            削減率 <span x-text="savingRate"></span>%
                        </p>
                    </div>
                </div>
            </section>

            {{-- メインモニター：経過日数と水分ゲージ --}}
            <section aria-label="シミュレーションモニター" class="plant-paper grid gap-6 rounded-xl border border-[color:var(--plant-line)] p-5 sm:p-6">
                <div class="grid grid-cols-1 gap-4 border-b border-[color:var(--plant-line)] pb-5 sm:grid-cols-3">
                    <div>
                        <span class="text-xs font-medium text-[color:var(--plant-muted)]">経過日数</span>
                        <div class="mt-1 flex items-baseline gap-2">
                            <span class="text-2xl font-bold sm:text-3xl">
                                3週間中 <span x-text="Math.floor(currentDemoDay)"></span>日目
                            </span>
                            <span class="text-xs text-[color:var(--plant-muted)]">
                                （<span x-text="currentDemoDay.toFixed(1)"></span> / 21.0日）
                            </span>
                        </div>
                    </div>

                    <div>
                        <span class="text-xs font-medium text-[color:var(--plant-muted)]">残り時間（実時間）</span>
                        <div class="mt-1 flex items-baseline gap-2">
                            <span class="text-2xl font-bold sm:text-3xl">
                                残り <span x-text="remainingSeconds"></span>秒
                            </span>
                            <span class="text-xs text-[color:var(--plant-muted)]">
                                （1秒 = <span x-text="daysPerSecond.toFixed(2)"></span>日）
                            </span>
                        </div>
                    </div>

                    <div>
                        <span class="text-xs font-medium text-[color:var(--plant-muted)]">次回予測日（F-08＋環境補正）</span>
                        <div class="mt-1">
                            <span class="text-2xl font-bold text-[color:var(--plant-action)]">
                                <span x-text="nextPredictedDay"></span>日目ごろ
                            </span>
                            <p class="mt-0.5 text-xs text-[color:var(--plant-muted)]" x-show="nextPredictedDate">
                                基準日換算：<span x-text="nextPredictedDate"></span>
                            </p>
                            {{-- 予測理由バッジ一覧 --}}
                            <div class="mt-2 flex flex-wrap gap-1.5" aria-label="予測補正の理由">
                                <span
                                    class="inline-flex items-center rounded-full border border-[color:var(--plant-line)] px-2.5 py-0.5 text-[11px] font-semibold text-[color:var(--plant-action)]"
                                    style="background-color: var(--plant-soft);"
                                >
                                    <span x-text="currentPreset.label"></span>
                                </span>
                                <template x-for="(reason, idx) in adjustmentReasons" :key="idx">
                                    <span class="inline-flex items-center rounded-full border border-[color:var(--plant-line)] px-2.5 py-0.5 text-[11px] font-medium text-[color:var(--plant-muted)]">
                                        <span x-text="reason"></span>
                                    </span>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 渇き具合ゲージ（数字＋色付きの棒＋状態ラベル） --}}
                <div class="grid gap-3">
                    <div class="flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <span class="text-xs font-medium text-[color:var(--plant-muted)]">現在の土の水分量</span>
                            <div class="mt-1 flex items-center gap-3">
                                <span class="text-4xl font-extrabold tracking-tight sm:text-5xl">
                                    <span x-text="Math.round(moisture)"></span>%
                                </span>
                                <span
                                    class="rounded-full px-3 py-1 text-xs font-bold"
                                    :style="statusBadgeStyle"
                                    x-text="statusLabel"
                                ></span>
                            </div>
                        </div>
                        <div class="text-right text-xs text-[color:var(--plant-muted)]">
                            <p>通知閾値：30%未満で渇き検知（乾燥 <span class="font-semibold" x-text="decayRatePerDay"></span>%/日）</p>
                            <p class="mt-0.5">水やり回数：<span class="font-semibold" x-text="wateredCount"></span>回（計 <span x-text="totalWaterMl"></span>ml）</p>
                        </div>
                    </div>

                    {{-- プログレスバー --}}
                    <div class="relative h-9 w-full overflow-hidden rounded-full border border-[color:var(--plant-line)]" style="background-color: var(--plant-soft);">
                        {{-- 30%閾値ライン --}}
                        <div
                            class="absolute bottom-0 top-0 z-10 w-0.5"
                            style="left: 30%; background-color: var(--plant-danger);"
                            title="通知ライン（30%）"
                        ></div>
                        <div
                            class="h-full rounded-full transition-all duration-100 ease-linear"
                            :style="`width: ${moisture}%; background-color: ${barHexColor};`"
                        ></div>
                    </div>
                    <div class="flex justify-between px-1 text-xs text-[color:var(--plant-muted)]">
                        <span>0%（カラカラ）</span>
                        <span class="font-semibold text-[color:var(--plant-danger)]">30%（通知ライン）</span>
                        <span>70%（うるおい）</span>
                        <span>100%</span>
                    </div>
                </div>

                {{-- 操作ボタン --}}
                <div class="flex flex-wrap items-center gap-3 pt-2">
                    <button
                        type="button"
                        @click="waterPlant()"
                        :disabled="isSubmitting"
                        style="background-color: #0284c7; color: #ffffff;"
                        class="inline-flex min-h-12 flex-1 min-w-[220px] items-center justify-center gap-2 rounded-xl px-5 py-3 text-base font-bold shadow-sm transition hover:opacity-90 disabled:opacity-50"
                    >
                        <span x-text="`水やりした（${recommendedWaterMl}ml・水分100%へ回復）`"></span>
                    </button>

                    <button
                        type="button"
                        @click="toggleStartPause()"
                        x-show="!isFinished"
                        :style="isRunning
                            ? 'background-color: #f59e0b; color: #18241d;'
                            : 'background-color: var(--plant-action); color: var(--plant-action-ink);'"
                        class="inline-flex min-h-12 items-center justify-center rounded-xl px-6 py-3 text-base font-bold shadow-sm transition hover:opacity-90"
                    >
                        <span x-text="isRunning ? '一時停止' : (currentDemoDay > 0 ? '再開する' : 'デモ開始')"></span>
                    </button>

                    <button
                        type="button"
                        @click="resetSimulation()"
                        :disabled="isSubmitting"
                        class="plant-secondary inline-flex min-h-12 items-center justify-center rounded-xl border border-[color:var(--plant-line)] px-5 py-3 text-sm font-semibold transition"
                    >
                        リセット（0日目へ）
                    </button>
                </div>
            </section>

            {{-- 通知ログ & 速度設定 --}}
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                {{-- 通知ログ --}}
                <section aria-labelledby="demo-log-heading" class="plant-paper rounded-xl border border-[color:var(--plant-line)] p-5 sm:p-6">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 id="demo-log-heading" class="text-base font-bold">
                            通知・操作ログ
                        </h2>
                        <span class="rounded-full border border-[color:var(--plant-line)] px-2.5 py-0.5 text-xs text-[color:var(--plant-muted)]">
                            <span x-text="hasLineLinked ? 'LINE連携済み' : 'LINE未連携'"></span>
                        </span>
                    </div>

                    <div class="max-h-56 space-y-2 overflow-y-auto text-sm">
                        <template x-if="logs.length === 0">
                            <p class="py-6 text-center text-xs text-[color:var(--plant-muted)]">
                                「デモ開始」を押すと、水分が30%を下回ったタイミングでここに通知ログが記録されます。
                            </p>
                        </template>
                        <template x-for="(log, index) in logs" :key="index">
                            <div
                                class="flex items-start justify-between gap-2 rounded-lg border p-3 text-xs"
                                :style="log.type === 'notify'
                                    ? 'border-color: var(--plant-danger); background-color: var(--plant-soft);'
                                    : 'border-color: var(--plant-action); background-color: var(--plant-soft);'"
                            >
                                <span class="font-medium" x-text="log.message"></span>
                                <span class="shrink-0 text-[color:var(--plant-muted)]" x-text="log.time"></span>
                            </div>
                        </template>
                    </div>
                </section>

                {{-- 発表調整用の設定パネル --}}
                <section aria-labelledby="demo-setting-heading" class="plant-paper grid gap-4 rounded-xl border border-[color:var(--plant-line)] p-5 sm:p-6">
                    <div>
                        <h2 id="demo-setting-heading" class="text-base font-bold">
                            シミュレーション速度・乾燥設定
                        </h2>
                        <p class="mt-1 text-xs text-[color:var(--plant-muted)]">
                            発表の持ち時間に合わせて1分の長さや乾燥スピードを手動微調整できます（プリセット選択時は自動で切り替わります）。
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="demo-duration-input" class="mb-1 block text-xs font-medium text-[color:var(--plant-muted)]">
                                21日間の再生秒数（秒）
                            </label>
                            <input
                                id="demo-duration-input"
                                type="number"
                                min="10"
                                max="300"
                                x-model.number="totalDurationSeconds"
                                :disabled="isRunning"
                                class="w-full rounded-lg border border-[color:var(--plant-field-line)] px-3 py-2 text-sm"
                                style="background-color: var(--plant-paper); color: var(--plant-ink);"
                            >
                        </div>
                        <div>
                            <label for="demo-decay-input" class="mb-1 block text-xs font-medium text-[color:var(--plant-muted)]">
                                1日あたりの水分減少（%）
                            </label>
                            <input
                                id="demo-decay-input"
                                type="number"
                                min="1"
                                max="50"
                                x-model.number="decayRatePerDay"
                                :disabled="isRunning"
                                class="w-full rounded-lg border border-[color:var(--plant-field-line)] px-3 py-2 text-sm"
                                style="background-color: var(--plant-paper); color: var(--plant-ink);"
                            >
                        </div>
                    </div>

                    <div class="rounded-lg border border-[color:var(--plant-line)] p-3 text-xs text-[color:var(--plant-muted)]">
                        計算式：水分(%) = max(0, 100 − <span x-text="decayRatePerDay"></span> × 最後の水やりからの経過日数)
                    </div>
                </section>
            </div>
        </section>
    </div>

    <script>
        function demoSimulation(config) {
            const presets = config.presets;
            const initialPreset = presets[config.initialPresetKey] || presets.foliage;

            return {
                waterUrl: config.waterUrl,
                resetUrl: config.resetUrl,
                notifyUrl: config.notifyUrl,
                csrfToken: config.csrfToken,
                presets: presets,
                hasLineLinked: config.hasLineLinked,

                // プリセット・環境設定
                selectedPresetKey: initialPreset.key,
                selectedSeason: config.initialSeason || 'auto',
                selectedEnvironment: config.initialEnvironment || 'standard',
                resolvedAutoSeason: config.resolvedAutoSeason || 'winter',
                dailyBaseMl: initialPreset.daily_base_ml,
                recommendedWaterMl: initialPreset.recommended_water_ml,
                defaultIntervalDays: initialPreset.default_interval_days,

                // 設定値（21日を60秒で進行）
                totalDemoDays: 21,
                totalDurationSeconds: 60,
                decayRatePerDay: initialPreset.decay_rate_per_day,

                // 状態変数
                isRunning: false,
                isFinished: false,
                isSubmitting: false,
                currentDemoDay: 0,
                lastWateredDemoDay: 0,
                notifiedInCurrentCycle: false,
                timerId: null,

                // 記録・予測データ
                wateredCount: config.initialLogCount,
                totalWaterMl: config.initialTotalWaterMl,
                nextPredictedDay: config.initialNextPredictedDay,
                nextPredictedDate: config.initialNextPredictedDate,
                logs: [],

                get currentPreset() {
                    return this.presets[this.selectedPresetKey] || this.presets.foliage;
                },

                get effectiveSeason() {
                    return this.selectedSeason === 'auto' ? this.resolvedAutoSeason : this.selectedSeason;
                },

                get adjustmentDays() {
                    let days = 0;
                    if (this.effectiveSeason === 'summer') days -= 1;
                    if (this.effectiveSeason === 'winter') days += 2;
                    if (this.selectedEnvironment === 'sunny_ac') days -= 1;
                    return days;
                },

                get adjustmentReasons() {
                    const reasons = [];
                    if (this.effectiveSeason === 'summer') {
                        reasons.push('夏場のため -1日補正');
                    } else if (this.effectiveSeason === 'winter') {
                        reasons.push('冬場のため +2日補正');
                    } else {
                        reasons.push('春・秋（標準気候）±0日');
                    }

                    if (this.selectedEnvironment === 'sunny_ac') {
                        reasons.push('日当たり・エアコン強めのため -1日補正');
                    }
                    return reasons;
                },

                seasonLabel(seasonKey) {
                    const map = {
                        summer: '夏',
                        spring_autumn: '春・秋',
                        winter: '冬',
                    };
                    return map[seasonKey] || '標準';
                },

                selectPreset(presetKey) {
                    if (this.isRunning || !this.presets[presetKey]) return;
                    const preset = this.presets[presetKey];
                    this.selectedPresetKey = preset.key;
                    this.decayRatePerDay = preset.decay_rate_per_day;
                    this.dailyBaseMl = preset.daily_base_ml;
                    this.recommendedWaterMl = preset.recommended_water_ml;
                    this.defaultIntervalDays = preset.default_interval_days;
                    this.recalculatePreviewPrediction();
                },

                onConditionChanged() {
                    if (this.isRunning) return;
                    this.recalculatePreviewPrediction();
                },

                recalculatePreviewPrediction() {
                    const baseInterval = Math.max(1, this.defaultIntervalDays + this.adjustmentDays);
                    const predictedDay = Math.round((this.lastWateredDemoDay + baseInterval) * 10) / 10;
                    this.nextPredictedDay = predictedDay;

                    const targetDate = new Date();
                    targetDate.setDate(targetDate.getDate() + Math.round(predictedDay));
                    const yyyy = targetDate.getFullYear();
                    const mm = String(targetDate.getMonth() + 1).padStart(2, '0');
                    const dd = String(targetDate.getDate()).padStart(2, '0');
                    this.nextPredictedDate = `${yyyy}/${mm}/${dd}`;
                },

                get daysPerSecond() {
                    const duration = Math.max(1, Number(this.totalDurationSeconds) || 60);
                    return this.totalDemoDays / duration;
                },

                get remainingSeconds() {
                    const remainingDays = Math.max(0, this.totalDemoDays - this.currentDemoDay);
                    return Math.ceil(remainingDays / this.daysPerSecond);
                },

                get moisture() {
                    const elapsedSinceWater = Math.max(0, this.currentDemoDay - this.lastWateredDemoDay);
                    const value = 100 - this.decayRatePerDay * elapsedSinceWater;
                    return Math.max(0, Math.min(100, value));
                },

                get statusLabel() {
                    if (this.moisture >= 70) return 'うるおい';
                    if (this.moisture >= 30) return 'そろそろ';
                    return '乾いた';
                },

                get barHexColor() {
                    if (this.moisture >= 70) return 'var(--plant-calendar-record, #16a34a)';
                    if (this.moisture >= 30) return 'var(--plant-calendar-prediction, #f59e0b)';
                    return 'var(--plant-danger)';
                },

                get statusBadgeStyle() {
                    if (this.moisture >= 70) {
                        return 'background-color: var(--plant-soft); color: var(--plant-action); border: 1px solid var(--plant-line);';
                    }
                    if (this.moisture >= 30) {
                        return 'background-color: var(--plant-soft); color: var(--plant-overdue-text, var(--plant-danger)); border: 1px solid var(--plant-line);';
                    }
                    return 'background-color: var(--plant-soft); color: var(--plant-danger); border: 1px solid var(--plant-danger);';
                },

                get scheduledTotalMl() {
                    return this.dailyBaseMl * this.totalDemoDays;
                },

                get savedWaterMl() {
                    return this.scheduledTotalMl - this.totalWaterMl;
                },

                get savingRate() {
                    if (this.scheduledTotalMl <= 0) return 0;
                    return Math.round((this.savedWaterMl / this.scheduledTotalMl) * 100);
                },

                toggleStartPause() {
                    if (this.isRunning) {
                        this.stopTimer();
                    } else {
                        this.startTimer();
                    }
                },

                startTimer() {
                    if (this.isRunning || this.isFinished) return;
                    this.isRunning = true;

                    const tickMs = 100;
                    this.timerId = setInterval(() => {
                        this.currentDemoDay = Math.min(
                            this.totalDemoDays,
                            this.currentDemoDay + (this.daysPerSecond * (tickMs / 1000))
                        );

                        // 30%を下回ったら1回だけ通知を実行（F-14）
                        if (this.moisture < 30 && !this.notifiedInCurrentCycle) {
                            this.notifiedInCurrentCycle = true;
                            this.triggerDryNotification();
                        }

                        // 21日目到達で自動完了
                        if (this.currentDemoDay >= this.totalDemoDays) {
                            this.currentDemoDay = this.totalDemoDays;
                            this.isFinished = true;
                            this.stopTimer();
                        }
                    }, tickMs);
                },

                stopTimer() {
                    this.isRunning = false;
                    if (this.timerId) {
                        clearInterval(this.timerId);
                        this.timerId = null;
                    }
                },

                async triggerDryNotification() {
                    const daySnapshot = this.currentDemoDay.toFixed(1);
                    const moistureSnapshot = Math.floor(this.moisture);

                    try {
                        const res = await fetch(this.notifyUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                            },
                            body: JSON.stringify({
                                demo_day: Number(daySnapshot),
                                moisture: moistureSnapshot,
                                preset: this.selectedPresetKey,
                            }),
                        });
                        const data = await res.json();
                        this.logs.unshift({
                            type: 'notify',
                            message: `${daySnapshot}日目（水分${moistureSnapshot}%）：${data.message}`,
                            time: data.sent_at || new Date().toTimeString().slice(0, 8),
                        });
                    } catch (e) {
                        this.logs.unshift({
                            type: 'notify',
                            message: `${daySnapshot}日目（水分${moistureSnapshot}%）：渇き検知（通信エラー）`,
                            time: new Date().toTimeString().slice(0, 8),
                        });
                    }
                },

                async waterPlant() {
                    if (this.isSubmitting) return;
                    this.isSubmitting = true;

                    const daySnapshot = Number(this.currentDemoDay.toFixed(1));
                    const waterAmount = this.recommendedWaterMl;
                    // 水分100%と通知フラグを即時リセット（F-15）
                    this.lastWateredDemoDay = this.currentDemoDay;
                    this.notifiedInCurrentCycle = false;

                    try {
                        const res = await fetch(this.waterUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                            },
                            body: JSON.stringify({
                                demo_day: daySnapshot,
                                amount_ml: waterAmount,
                                preset: this.selectedPresetKey,
                                season: this.selectedSeason,
                                environment: this.selectedEnvironment,
                            }),
                        });
                        const data = await res.json();
                        if (data.status === 'ok') {
                            this.wateredCount = data.watered_count;
                            this.totalWaterMl = data.total_water_ml;
                            this.nextPredictedDay = data.next_predicted_day;
                            this.nextPredictedDate = data.next_predicted_date;
                            this.logs.unshift({
                                type: 'water',
                                message: `${daySnapshot}日目：水やり記録（${waterAmount}ml）保存 → 次回予測 ${data.next_predicted_day}日目ごろ`,
                                time: data.recorded_at || new Date().toTimeString().slice(0, 8),
                            });
                        }
                    } finally {
                        this.isSubmitting = false;
                    }
                },

                async resetSimulation() {
                    if (this.isSubmitting) return;
                    this.stopTimer();
                    this.isSubmitting = true;

                    try {
                        const res = await fetch(this.resetUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                            },
                            body: JSON.stringify({
                                preset: this.selectedPresetKey,
                                season: this.selectedSeason,
                                environment: this.selectedEnvironment,
                            }),
                        });
                        const data = await res.json();
                        this.currentDemoDay = 0;
                        this.lastWateredDemoDay = 0;
                        this.notifiedInCurrentCycle = false;
                        this.isFinished = false;
                        this.wateredCount = data.watered_count ?? 0;
                        this.totalWaterMl = data.total_water_ml ?? 0;
                        this.nextPredictedDay = data.next_predicted_day ?? Math.max(1, this.defaultIntervalDays + this.adjustmentDays);
                        this.nextPredictedDate = data.next_predicted_date ?? null;
                        this.logs = [];
                    } finally {
                        this.isSubmitting = false;
                    }
                },
            };
        }
    </script>
</x-app-layout>
