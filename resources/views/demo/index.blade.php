<x-app-layout plant-theme>
    <div
        lang="ja"
        x-data="demoSimulation({
            waterUrl: '{{ route('demo.water') }}',
            resetUrl: '{{ route('demo.reset') }}',
            notifyUrl: '{{ route('demo.notify') }}',
            csrfToken: '{{ csrf_token() }}',
            threshold: {{ (int) $threshold }},
            presets: @js($presets),
            pots: @js($pots),
            weathers: @js($weathers),
            locations: @js($locations),
            defaultLocation: @js($defaultLocation),
            defaultWeather: @js($defaultWeather),
            autoWeather: @js($autoWeather),
            rainRecovery: {{ (float) $rainRecovery }},
            initialSeason: @js($initialSeason),
            initialEnvironment: @js($initialEnvironment),
            resolvedAutoSeason: @js($resolvedAutoSeason),
            hasLineLinked: {{ $hasLineLinked ? 'true' : 'false' }},
        })"
    >
        <section aria-labelledby="demo-heading" class="mx-auto grid max-w-6xl gap-6 px-4 pb-12 pt-6 sm:gap-8 sm:px-6 sm:pt-9">
            <header class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <div>
                    <h1 id="demo-heading" class="text-2xl font-bold tracking-tight sm:text-3xl">
                        発表用シミュレーション（デモ画面）
                    </h1>
                    <p class="mt-1 text-sm text-[color:var(--plant-muted)]">
                        複数の植木鉢の3週間（21日間）の乾燥・通知検知・水やり予測のサイクルを約1分で再現します
                    </p>
                </div>
                <span class="plant-paper inline-flex items-center rounded-full border border-[color:var(--plant-line)] px-3 py-1.5 text-xs font-semibold">
                    対象：{{ $potNames[0] }} ほか{{ count($potNames) - 1 }}鉢（デモ専用）
                </span>
            </header>

            {{-- 季節・室内環境（予測日の補正）と天気（乾く速さ）の設定 --}}
            <section aria-labelledby="demo-preset-heading" class="plant-paper grid gap-5 rounded-xl border border-[color:var(--plant-line)] p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 id="demo-preset-heading" class="text-base font-bold">
                            育成環境・天気の設定
                        </h2>
                        <p class="mt-0.5 text-xs text-[color:var(--plant-muted)]">
                            季節・室内環境は次回水やり予測日を補正し、天気と置き場所は水分の減り方（乾燥スピード）を変えます
                        </p>
                    </div>
                    <span
                        x-show="isRunning"
                        class="rounded-full border border-[color:var(--plant-line)] px-3 py-1 text-xs font-semibold"
                        style="background-color: var(--plant-soft); color: var(--plant-overdue-text, var(--plant-danger));"
                    >
                        ※季節・室内環境はシミュレーション停止中に変更できます
                    </span>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="demo-season-select" class="mb-1 block text-xs font-medium text-[color:var(--plant-muted)]">
                            季節設定（予測日の補正）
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
                            室内環境（予測日の補正）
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

                    <div>
                        <label for="demo-weather-select" class="mb-1 block text-xs font-medium text-[color:var(--plant-muted)]">
                            天気（乾燥スピード・実行中も変更可）
                        </label>
                        <select
                            id="demo-weather-select"
                            x-model="weatherMode"
                            class="w-full rounded-lg border border-[color:var(--plant-field-line)] px-3 py-2 text-sm"
                            style="background-color: var(--plant-paper); color: var(--plant-ink);"
                        >
                            <option value="auto">自動（日替わり）</option>
                            <template x-for="(w, key) in weathers" :key="key">
                                <option :value="key" x-text="w.label"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-[11px] font-medium">
                    <span
                        class="inline-flex items-center rounded-full border border-[color:var(--plant-line)] px-2.5 py-0.5 font-semibold text-[color:var(--plant-action)]"
                        style="background-color: var(--plant-soft);"
                    >
                        いまの天気：<span x-text="weathers[currentWeather].label"></span>
                    </span>
                    <template x-for="(reason, idx) in adjustmentReasons" :key="idx">
                        <span class="inline-flex items-center rounded-full border border-[color:var(--plant-line)] px-2.5 py-0.5 text-[color:var(--plant-muted)]">
                            <span x-text="reason"></span>
                        </span>
                    </template>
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
                    <span class="text-xs text-[color:var(--plant-muted)]">
                        ※植木鉢ごとの設定値（1回の給水量・基準量/日）による計算例
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[34rem] text-left text-sm">
                        <thead class="text-xs text-[color:var(--plant-muted)]">
                            <tr>
                                <th class="py-2 pr-3 font-medium">植木鉢</th>
                                <th class="py-2 pr-3 text-right font-medium">定時灌水の想定（ml）</th>
                                <th class="py-2 pr-3 text-right font-medium">実際の給水量（ml）</th>
                                <th class="py-2 pr-3 text-right font-medium">節水量（ml）</th>
                                <th class="py-2 text-right font-medium">削減率</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="row in results.rows" :key="row.slot">
                                <tr class="border-t border-[color:var(--plant-line)]">
                                    <td class="py-2 pr-3 font-medium" x-text="row.name"></td>
                                    <td class="py-2 pr-3 text-right" x-text="row.scheduled.toLocaleString()"></td>
                                    <td class="py-2 pr-3 text-right" x-text="`${row.actual.toLocaleString()}（${row.count}回）`"></td>
                                    <td class="py-2 pr-3 text-right font-semibold text-[color:var(--plant-action)]" x-text="row.saved.toLocaleString()"></td>
                                    <td class="py-2 text-right" x-text="`${row.rate}%`"></td>
                                </tr>
                            </template>
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-[color:var(--plant-line)] font-bold">
                                <td class="py-2 pr-3">合計</td>
                                <td class="py-2 pr-3 text-right" x-text="results.scheduled.toLocaleString()"></td>
                                <td class="py-2 pr-3 text-right" x-text="`${results.actual.toLocaleString()}（${results.count}回）`"></td>
                                <td class="py-2 pr-3 text-right text-[color:var(--plant-action)]" x-text="results.saved.toLocaleString()"></td>
                                <td class="py-2 text-right text-[color:var(--plant-action)]" x-text="`${results.rate}%`"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            {{-- 全体の操作：経過日数・残り時間・開始/リセット --}}
            <section aria-label="シミュレーションの操作" class="plant-paper grid gap-5 rounded-xl border border-[color:var(--plant-line)] p-5 sm:p-6">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        @click="toggleStartPause()"
                        x-show="!isFinished"
                        :style="isRunning
                            ? 'background-color: #f59e0b; color: #18241d;'
                            : 'background-color: var(--plant-action); color: var(--plant-action-ink);'"
                        class="inline-flex min-h-12 min-w-[160px] items-center justify-center rounded-xl px-6 py-3 text-base font-bold shadow-sm transition hover:opacity-90"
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

                    <p class="text-xs text-[color:var(--plant-muted)]" x-show="isLocked">
                        植物を変えるには、リセットして0日目に戻してください。
                    </p>
                    <p class="text-xs text-[color:var(--plant-muted)]" x-show="!isLocked">
                        開始前に、各植木鉢の植物を選べます。置き場所は実行中も変えられます。
                    </p>
                </div>
            </section>

            {{-- 植木鉢ごとのモニター --}}
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                <template x-for="pot in pots" :key="pot.slot">
                    <section :aria-label="`植木鉢${pot.slot}のモニター`" class="plant-paper grid content-start gap-4 rounded-xl border border-[color:var(--plant-line)] p-5">
                        <div class="grid grid-cols-2 gap-3">
                            <div class="grid gap-1">
                                <label :for="`demo-plant-select-${pot.slot}`" class="text-xs font-medium text-[color:var(--plant-muted)]">
                                    鉢<span x-text="pot.slot"></span>の植物
                                </label>
                                <select
                                    :id="`demo-plant-select-${pot.slot}`"
                                    @change="selectPreset(pot, $event.target)"
                                    :disabled="isLocked || pot.busy"
                                    class="w-full rounded-lg border border-[color:var(--plant-field-line)] px-2 py-2 text-sm font-semibold"
                                    style="background-color: var(--plant-paper); color: var(--plant-ink);"
                                >
                                    <template x-for="p in Object.values(presets)" :key="p.key">
                                        <option :value="p.key" :selected="p.key === pot.presetKey" x-text="p.label"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="grid gap-1">
                                <label :for="`demo-location-select-${pot.slot}`" class="text-xs font-medium text-[color:var(--plant-muted)]">
                                    置き場所
                                </label>
                                <select
                                    :id="`demo-location-select-${pot.slot}`"
                                    x-model="pot.location"
                                    class="w-full rounded-lg border border-[color:var(--plant-field-line)] px-2 py-2 text-sm font-semibold"
                                    style="background-color: var(--plant-paper); color: var(--plant-ink);"
                                >
                                    <template x-for="l in locations" :key="l.key">
                                        <option :value="l.key" x-text="l.label"></option>
                                    </template>
                                </select>
                            </div>
                        </div>

                        <p class="text-xs text-[color:var(--plant-muted)]" x-text="presetOf(pot).description"></p>

                        {{-- 渇き具合：数字＋色付きの棒＋状態ラベル --}}
                        <div class="grid gap-2">
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="text-4xl font-extrabold tracking-tight">
                                    <span x-text="Math.round(moisture(pot))"></span>%
                                </span>
                                <span
                                    class="rounded-full px-3 py-1 text-xs font-bold"
                                    :style="badgeStyle(pot)"
                                    x-text="statusLabel(pot)"
                                ></span>
                            </div>

                            <div class="relative h-7 w-full overflow-hidden rounded-full border border-[color:var(--plant-line)]" style="background-color: var(--plant-soft);">
                                <div
                                    class="absolute bottom-0 top-0 z-10 w-0.5"
                                    :style="`left: ${threshold}%; background-color: var(--plant-danger);`"
                                    :title="`通知ライン（${threshold}%）`"
                                ></div>
                                <div
                                    class="h-full rounded-full transition-all duration-100 ease-linear"
                                    :style="`width: ${moisture(pot)}%; background-color: ${barColor(pot)};`"
                                ></div>
                            </div>
                            <div class="flex justify-between px-1 text-xs text-[color:var(--plant-muted)]">
                                <span>0%</span>
                                <span class="font-semibold text-[color:var(--plant-danger)]" x-text="`${threshold}%（通知ライン）`"></span>
                                <span>100%</span>
                            </div>
                        </div>

                        <dl class="grid gap-1 text-xs text-[color:var(--plant-muted)]">
                            <div class="flex justify-between gap-2">
                                <dt>乾く速さ</dt>
                                <dd class="font-semibold" x-text="decayText(pot)"></dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt>天気・場所の影響</dt>
                                <dd class="font-semibold" x-text="`${weathers[currentWeather].label}・${locationLabel(pot)}：×${weatherFactor(pot).toFixed(1)}`"></dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt>水やり回数</dt>
                                <dd class="font-semibold" x-text="`${pot.wateredCount}回（計 ${pot.totalWaterMl}ml）`"></dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt>次回予測日（F-08＋環境補正）</dt>
                                <dd class="font-semibold text-[color:var(--plant-action)]" x-text="`${pot.nextPredictedDay}日目ごろ`"></dd>
                            </div>
                        </dl>

                        <button
                            type="button"
                            @click="waterPot(pot)"
                            :disabled="pot.busy"
                            style="background-color: #0284c7; color: #ffffff;"
                            class="inline-flex min-h-12 w-full items-center justify-center rounded-xl px-4 py-3 text-sm font-bold shadow-sm transition hover:opacity-90 disabled:opacity-50"
                        >
                            <span x-text="`水やりした（${presetOf(pot).recommended_water_ml}ml・水分100%へ回復）`"></span>
                        </button>
                    </section>
                </template>
            </div>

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
                                「デモ開始」を押すと、水分が通知ラインを下回った植木鉢ごとに、ここへ通知ログが記録されます。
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
                <section aria-labelledby="demo-setting-heading" class="plant-paper grid content-start gap-4 rounded-xl border border-[color:var(--plant-line)] p-5 sm:p-6">
                    <div>
                        <h2 id="demo-setting-heading" class="text-base font-bold">
                            シミュレーション速度・乾燥設定
                        </h2>
                        <p class="mt-1 text-xs text-[color:var(--plant-muted)]">
                            発表の持ち時間に合わせて、1分の長さと全体の乾燥スピードを調整できます。植物ごとの乾く速さは、植物の種類で決まります。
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
                            <label for="demo-scale-input" class="mb-1 block text-xs font-medium text-[color:var(--plant-muted)]">
                                乾燥スピードの倍率（×）
                            </label>
                            <input
                                id="demo-scale-input"
                                type="number"
                                min="0.5"
                                max="3"
                                step="0.1"
                                x-model.number="decayScale"
                                :disabled="isRunning"
                                class="w-full rounded-lg border border-[color:var(--plant-field-line)] px-3 py-2 text-sm"
                                style="background-color: var(--plant-paper); color: var(--plant-ink);"
                            >
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="text-[color:var(--plant-muted)]">
                                <tr>
                                    <th class="py-1 pr-2 font-medium">植物</th>
                                    <th class="py-1 pr-2 text-right font-medium">1日の減少</th>
                                    <th class="py-1 text-right font-medium">給水/回</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="p in Object.values(presets)" :key="p.key">
                                    <tr class="border-t border-[color:var(--plant-line)]">
                                        <td class="py-1 pr-2 font-medium" x-text="p.label"></td>
                                        <td class="py-1 pr-2 text-right" x-text="`${p.decay_rate_per_day}%`"></td>
                                        <td class="py-1 text-right" x-text="`${p.recommended_water_ml}ml`"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="text-[color:var(--plant-muted)]">
                                <tr>
                                    <th class="py-1 pr-2 font-medium">天気</th>
                                    <th class="py-1 pr-2 text-right font-medium">屋内</th>
                                    <th class="py-1 text-right font-medium">屋外</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(w, key) in weathers" :key="key">
                                    <tr class="border-t border-[color:var(--plant-line)]">
                                        <td class="py-1 pr-2 font-medium" x-text="w.label"></td>
                                        <td class="py-1 pr-2 text-right" x-text="`×${Number(w.indoor).toFixed(1)}`"></td>
                                        <td class="py-1 text-right" x-text="`×${Number(w.outdoor).toFixed(1)}`"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="rounded-lg border border-[color:var(--plant-line)] p-3 text-xs text-[color:var(--plant-muted)]">
                        計算式：水分は「植物ごとの減少率 × 倍率 × 天気・場所の係数」ずつ減り（下限0%）、水やりで100%に戻ります。基準は屋内・曇り（×1.0）です。屋外で雨が降ると、減少率の×<span x-text="rainRecovery"></span>ぶん補われ、差し引き1日あたり減少率と同じだけ回復します（屋内は雨が当たらないので回復しません）。これは発表用の推定で、実測値ではありません。
                    </div>
                </section>
            </div>
        </section>
    </div>

    <script>
        function demoSimulation(config) {
            return {
                waterUrl: config.waterUrl,
                resetUrl: config.resetUrl,
                notifyUrl: config.notifyUrl,
                csrfToken: config.csrfToken,
                threshold: config.threshold,
                presets: config.presets,
                weathers: config.weathers,
                locations: config.locations,
                autoWeather: config.autoWeather,
                rainRecovery: config.rainRecovery,
                hasLineLinked: config.hasLineLinked,
                resolvedAutoSeason: config.resolvedAutoSeason || 'winter',

                // 季節・室内環境（予測日の補正）と天気（乾燥スピード）
                selectedSeason: config.initialSeason || 'auto',
                selectedEnvironment: config.initialEnvironment || 'standard',
                weatherMode: config.defaultWeather || 'cloudy',

                // 設定値（21日を60秒で進行。減少率は植物ごと、全体に倍率をかける）
                totalDemoDays: 21,
                totalDurationSeconds: 60,
                decayScale: 1,

                // 状態変数
                isRunning: false,
                isFinished: false,
                isSubmitting: false,
                currentDemoDay: 0,
                timerId: null,
                logs: [],

                // 植木鉢ごとの状態（サーバーの値に、画面だけで使う値を足す）
                pots: config.pots.map((pot) => ({
                    ...pot,
                    location: config.defaultLocation || 'indoor',
                    level: 100,
                    lastWateredDemoDay: 0,
                    notified: false,
                    busy: false,
                })),

                get isLocked() {
                    return this.isRunning || this.currentDemoDay > 0;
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

                presetOf(pot) {
                    return this.presets[pot.presetKey] || this.presets.foliage;
                },

                locationLabel(pot) {
                    const found = this.locations.find((l) => l.key === pot.location);
                    return found ? found.label : '屋内';
                },

                onConditionChanged() {
                    if (this.isRunning) return;
                    this.pots.forEach((pot) => this.recalculatePreviewPrediction(pot));
                },

                recalculatePreviewPrediction(pot) {
                    const baseInterval = Math.max(1, this.presetOf(pot).default_interval_days + this.adjustmentDays);
                    const predictedDay = Math.round((pot.lastWateredDemoDay + baseInterval) * 10) / 10;
                    pot.nextPredictedDay = predictedDay;

                    const targetDate = new Date();
                    targetDate.setDate(targetDate.getDate() + Math.round(predictedDay));
                    const yyyy = targetDate.getFullYear();
                    const mm = String(targetDate.getMonth() + 1).padStart(2, '0');
                    const dd = String(targetDate.getDate()).padStart(2, '0');
                    pot.nextPredictedDate = `${yyyy}/${mm}/${dd}`;
                },

                get daysPerSecond() {
                    const duration = Math.max(1, Number(this.totalDurationSeconds) || 60);
                    return this.totalDemoDays / duration;
                },

                get remainingSeconds() {
                    const remainingDays = Math.max(0, this.totalDemoDays - this.currentDemoDay);
                    return Math.ceil(remainingDays / this.daysPerSecond);
                },

                get currentWeather() {
                    if (this.weatherMode !== 'auto') return this.weatherMode;
                    const index = Math.min(this.autoWeather.length - 1, Math.floor(this.currentDemoDay));
                    return this.autoWeather[Math.max(0, index)];
                },

                weatherFactor(pot) {
                    return Number(this.weathers[this.currentWeather][pot.location === 'outdoor' ? 'outdoor' : 'indoor']);
                },

                // 屋外で雨が降っているときは、雨で補われる水分
                rainGain(pot) {
                    return (this.currentWeather === 'rainy' && pot.location === 'outdoor') ? this.rainRecovery : 0;
                },

                // 1日あたりの水分の減り方（マイナスなら雨で増えている）
                effectiveDecay(pot) {
                    const base = Number(this.presetOf(pot).decay_rate_per_day);
                    return base * (Number(this.decayScale) || 1) * (this.weatherFactor(pot) - this.rainGain(pot));
                },

                daysToThreshold(pot) {
                    const rate = this.effectiveDecay(pot);
                    return rate > 0 ? ((100 - this.threshold) / rate).toFixed(1) : null;
                },

                decayText(pot) {
                    const rate = this.effectiveDecay(pot);
                    if (rate <= 0) return `1日 ${Math.abs(rate).toFixed(1)}%回復（雨で潤う）`;
                    return `1日 ${rate.toFixed(1)}%減（約${this.daysToThreshold(pot)}日で通知）`;
                },

                moisture(pot) {
                    return Math.max(0, Math.min(100, pot.level));
                },

                statusLabel(pot) {
                    const value = this.moisture(pot);
                    if (value >= 70) return 'うるおい';
                    if (value >= this.threshold) return 'そろそろ';
                    return '乾いた';
                },

                barColor(pot) {
                    const value = this.moisture(pot);
                    if (value >= 70) return 'var(--plant-calendar-record, #16a34a)';
                    if (value >= this.threshold) return 'var(--plant-calendar-prediction, #f59e0b)';
                    return 'var(--plant-danger)';
                },

                badgeStyle(pot) {
                    const value = this.moisture(pot);
                    if (value >= 70) {
                        return 'background-color: var(--plant-soft); color: var(--plant-action); border: 1px solid var(--plant-line);';
                    }
                    if (value >= this.threshold) {
                        return 'background-color: var(--plant-soft); color: var(--plant-overdue-text, var(--plant-danger)); border: 1px solid var(--plant-line);';
                    }
                    return 'background-color: var(--plant-soft); color: var(--plant-danger); border: 1px solid var(--plant-danger);';
                },

                get results() {
                    const rows = this.pots.map((pot) => {
                        const scheduled = this.presetOf(pot).daily_base_ml * this.totalDemoDays;
                        const saved = scheduled - pot.totalWaterMl;
                        return {
                            slot: pot.slot,
                            name: `鉢${pot.slot}：${this.presetOf(pot).label}`,
                            scheduled,
                            actual: pot.totalWaterMl,
                            count: pot.wateredCount,
                            saved,
                            rate: this.rateOf(saved, scheduled),
                        };
                    });
                    const scheduled = rows.reduce((sum, row) => sum + row.scheduled, 0);
                    const actual = rows.reduce((sum, row) => sum + row.actual, 0);
                    const count = rows.reduce((sum, row) => sum + row.count, 0);
                    const saved = scheduled - actual;

                    return { rows, scheduled, actual, count, saved, rate: this.rateOf(saved, scheduled) };
                },

                rateOf(saved, scheduled) {
                    if (scheduled <= 0) return 0;
                    return Math.round((saved / scheduled) * 100);
                },

                requestHeaders() {
                    return {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    };
                },

                nowLabel() {
                    return new Date().toTimeString().slice(0, 8);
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
                        const nextDay = Math.min(
                            this.totalDemoDays,
                            this.currentDemoDay + (this.daysPerSecond * (tickMs / 1000))
                        );
                        const step = nextDay - this.currentDemoDay;
                        // 天気・場所で変わる乾く速さで、水分を少しずつ増減させる
                        this.pots.forEach((pot) => {
                            pot.level = Math.max(0, Math.min(100, pot.level - this.effectiveDecay(pot) * step));
                        });
                        this.currentDemoDay = nextDay;

                        // 通知ラインを下回った植木鉢ごとに、1回の乾燥につき1回だけ通知（F-14）
                        this.pots.forEach((pot) => {
                            if (this.moisture(pot) < this.threshold && !pot.notified) {
                                pot.notified = true;
                                this.triggerDryNotification(pot);
                            } else if (this.moisture(pot) >= this.threshold) {
                                // 雨などで通知ラインを上回ったら、次に乾いたとき再び通知する
                                pot.notified = false;
                            }
                        });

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

                async triggerDryNotification(pot) {
                    const daySnapshot = this.currentDemoDay.toFixed(1);
                    const moistureSnapshot = Math.floor(this.moisture(pot));

                    try {
                        const res = await fetch(this.notifyUrl, {
                            method: 'POST',
                            headers: this.requestHeaders(),
                            body: JSON.stringify({
                                pot: pot.slot,
                                demo_day: Number(daySnapshot),
                                moisture: moistureSnapshot,
                                preset: pot.presetKey,
                            }),
                        });
                        const data = await res.json();
                        this.logs.unshift({
                            type: 'notify',
                            message: `${daySnapshot}日目（水分${moistureSnapshot}%）：${data.message}`,
                            time: data.sent_at || this.nowLabel(),
                        });
                    } catch (e) {
                        this.logs.unshift({
                            type: 'notify',
                            message: `${daySnapshot}日目（水分${moistureSnapshot}%）：鉢${pot.slot}の渇き検知（通信エラー）`,
                            time: this.nowLabel(),
                        });
                    }
                },

                async waterPot(pot) {
                    if (pot.busy) return;
                    pot.busy = true;

                    const daySnapshot = Number(this.currentDemoDay.toFixed(1));
                    const waterAmount = this.presetOf(pot).recommended_water_ml;
                    // 水分100%と通知フラグを即時リセット（F-15）
                    pot.level = 100;
                    pot.lastWateredDemoDay = this.currentDemoDay;
                    pot.notified = false;

                    try {
                        const res = await fetch(this.waterUrl, {
                            method: 'POST',
                            headers: this.requestHeaders(),
                            body: JSON.stringify({
                                pot: pot.slot,
                                demo_day: daySnapshot,
                                amount_ml: waterAmount,
                                preset: pot.presetKey,
                                season: this.selectedSeason,
                                environment: this.selectedEnvironment,
                            }),
                        });
                        const data = await res.json();
                        if (data.status === 'ok') {
                            pot.wateredCount = data.watered_count;
                            pot.totalWaterMl = data.total_water_ml;
                            pot.nextPredictedDay = data.next_predicted_day;
                            pot.nextPredictedDate = data.next_predicted_date;
                            this.logs.unshift({
                                type: 'water',
                                message: `${daySnapshot}日目：鉢${pot.slot}に水やり記録（${waterAmount}ml）保存 → 次回予測 ${data.next_predicted_day}日目ごろ`,
                                time: data.recorded_at || this.nowLabel(),
                            });
                        }
                    } finally {
                        pot.busy = false;
                    }
                },

                // 鉢の植物を変える。その鉢の水やり記録はサーバー側で消す（リセットと同じ）
                async selectPreset(pot, selectEl) {
                    const key = selectEl.value;
                    const previous = pot.presetKey;
                    if (this.isLocked || pot.busy || key === previous || !this.presets[key]) {
                        selectEl.value = previous;
                        return;
                    }
                    pot.busy = true;

                    try {
                        const data = await this.requestPotReset(pot, key);
                        pot.presetKey = key;
                        this.applyPotReset(pot, data, key);
                    } catch (e) {
                        selectEl.value = previous;
                        this.logs.unshift({
                            type: 'water',
                            message: `鉢${pot.slot}の植物を変更できませんでした`,
                            time: this.nowLabel(),
                        });
                    } finally {
                        pot.busy = false;
                    }
                },

                async requestPotReset(pot, presetKey) {
                    const res = await fetch(this.resetUrl, {
                        method: 'POST',
                        headers: this.requestHeaders(),
                        body: JSON.stringify({
                            pot: pot.slot,
                            preset: presetKey,
                            season: this.selectedSeason,
                            environment: this.selectedEnvironment,
                        }),
                    });
                    if (!res.ok) throw new Error('reset failed');
                    return await res.json();
                },

                applyPotReset(pot, data, presetKey) {
                    const preset = this.presets[presetKey] || this.presetOf(pot);
                    pot.level = 100;
                    pot.lastWateredDemoDay = 0;
                    pot.notified = false;
                    pot.wateredCount = data.watered_count ?? 0;
                    pot.totalWaterMl = data.total_water_ml ?? 0;
                    pot.nextPredictedDay = data.next_predicted_day
                        ?? Math.max(1, preset.default_interval_days + this.adjustmentDays);
                    pot.nextPredictedDate = data.next_predicted_date ?? null;
                },

                async resetSimulation() {
                    if (this.isSubmitting) return;
                    this.stopTimer();
                    this.isSubmitting = true;

                    try {
                        const results = await Promise.all(
                            this.pots.map((pot) => this.requestPotReset(pot, pot.presetKey))
                        );
                        this.currentDemoDay = 0;
                        this.isFinished = false;
                        this.logs = [];
                        this.pots.forEach((pot, index) => this.applyPotReset(pot, results[index], pot.presetKey));
                    } finally {
                        this.isSubmitting = false;
                    }
                },
            };
        }
    </script>
</x-app-layout>
