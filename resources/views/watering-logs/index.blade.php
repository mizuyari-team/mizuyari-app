<x-app-layout plant-theme>
    <x-plant-status />
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-[color:var(--plant-ink)]">
            {{ $plant->name }} の水やり履歴
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-3xl space-y-4 px-4 sm:px-6 lg:px-8">
            @forelse ($wateringLogs as $wateringLog)
                <article class="plant-paper rounded-xl border p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="font-semibold text-[color:var(--plant-ink)]">
                                {{ $wateringLog->watered_at->format('Y年m月d日 H:i') }}
                            </p>

                            <p class="mt-1 text-lg font-semibold text-[color:var(--plant-action)]">
                                {{ $wateringLog->amount_ml }} ml
                            </p>

                            @if ($wateringLog->memo)
                                <p class="mt-2 whitespace-pre-wrap text-sm text-[color:var(--plant-muted)]">
                                    {{ $wateringLog->memo }}
                                </p>
                            @endif
                        </div>

                        <div class="flex shrink-0 items-center gap-3">
                            <a href="{{ route('plants.watering-logs.edit', [$plant, $wateringLog]) }}"
                               class="text-sm font-semibold text-[color:var(--plant-action)] hover:underline">
                                編集
                            </a>

                            <form method="POST"
                                  action="{{ route('plants.watering-logs.destroy', [$plant, $wateringLog]) }}"
                                  onsubmit="return confirm('この水やり記録を削除しますか？')">
                                @csrf
                                @method('DELETE')

                                <button type="submit"
                                        class="text-sm font-semibold text-[color:var(--plant-danger)] hover:underline">
                                    削除
                                </button>
                            </form>
                        </div>
                    </div>
                </article>
            @empty
                <div class="plant-paper rounded-xl border p-8 text-center">
                    <p class="text-[color:var(--plant-muted)]">
                        まだ水やり記録がありません。
                    </p>
                </div>
            @endforelse

            {{ $wateringLogs->links() }}
        </div>
    </div>
</x-app-layout>