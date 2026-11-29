<x-layouts.app.sidebar title="Reporte de mermas">
    <flux:main>
        <div class="space-y-6 p-4 md:p-6">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-medium uppercase tracking-[0.2em] text-amber-300">Control de pérdidas</p>
                    <h1 class="mt-2 text-3xl font-bold text-white">Reporte de mermas</h1>
                    <p class="mt-1 text-sm text-zinc-400">Incluye mermas, ajustes negativos y valorización a costo promedio ponderado.</p>
                </div>
                <a href="{{ route('admin.inventory.index') }}" class="rounded-lg border border-zinc-700 px-4 py-2 text-sm text-zinc-200 transition hover:bg-zinc-800">
                    Volver al inventario
                </a>
            </header>

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="GET" action="{{ route('admin.inventory.waste-report') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-zinc-800 bg-zinc-900 p-4">
                <div>
                    <label for="waste-from" class="mb-1 block text-sm text-zinc-300">Desde</label>
                    <input id="waste-from" name="from" type="date" value="{{ $from }}" required class="rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-white">
                </div>
                <div>
                    <label for="waste-to" class="mb-1 block text-sm text-zinc-300">Hasta</label>
                    <input id="waste-to" name="to" type="date" value="{{ $to }}" required class="rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-white">
                </div>
                <button class="rounded-lg bg-indigo-600 px-4 py-2 font-medium text-white transition hover:bg-indigo-500">Filtrar</button>
            </form>

            <p class="text-xs text-zinc-500">
                Los movimientos históricos sin costo registrado se muestran como no valorizados y no se estiman retroactivamente.
            </p>

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-2xl border border-zinc-800 bg-zinc-900 p-5">
                    <p class="text-sm text-zinc-400">Movimientos de merma</p>
                    <p class="mt-2 text-3xl font-bold text-white">{{ number_format($movementCount) }}</p>
                    <p class="mt-1 text-xs text-zinc-500">{{ $from }} al {{ $to }}</p>
                </article>
                <article class="rounded-2xl border border-zinc-800 bg-zinc-900 p-5">
                    <p class="text-sm text-zinc-400">Insumos con mermas</p>
                    <p class="mt-2 text-3xl font-bold text-white">{{ number_format($totalsByIngredient->count()) }}</p>
                    <p class="mt-1 text-xs text-zinc-500">Cantidades agrupadas por unidad base</p>
                </article>
                <article class="rounded-2xl border border-zinc-800 bg-zinc-900 p-5">
                    <p class="text-sm text-zinc-400">Valor de mermas valorizadas</p>
                    <p class="mt-2 text-3xl font-bold text-white">S/ {{ number_format($wasteValue, 2) }}</p>
                    <p class="mt-1 text-xs text-zinc-500">{{ $unvaluedWasteCount }} movimientos sin costo</p>
                </article>
                <article class="rounded-2xl border border-orange-900/60 bg-zinc-900 p-5">
                    <p class="text-sm text-orange-300">Ajustes negativos</p>
                    <p class="mt-2 text-3xl font-bold text-white">{{ number_format($negativeAdjustmentCount) }}</p>
                    <p class="mt-1 text-xs text-zinc-400">S/ {{ number_format($negativeAdjustmentValue, 2) }} valorizados · {{ $unvaluedAdjustmentCount }} sin costo</p>
                </article>
            </section>

            <section class="overflow-hidden rounded-2xl border border-zinc-800 bg-zinc-900">
                <div class="border-b border-zinc-800 px-5 py-4">
                    <h2 class="text-lg font-semibold text-white">Totales por insumo</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-zinc-800/70 text-xs uppercase text-zinc-400">
                            <tr>
                                <th class="px-5 py-3 font-medium">Insumo</th>
                                <th class="px-5 py-3 font-medium">Cantidad perdida</th>
                                <th class="px-5 py-3 font-medium">Valor (S/)</th>
                                <th class="px-5 py-3 font-medium">Movimientos</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-800">
                            @forelse ($totalsByIngredient as $total)
                                <tr class="text-zinc-300">
                                    <td class="px-5 py-3">{{ $total->ingredient_name }}</td>
                                    <td class="px-5 py-3">{{ number_format((float) $total->total_quantity, 3) }} {{ $total->unit }}</td>
                                    <td class="px-5 py-3">
                                        {{ number_format((float) $total->total_value, 2) }}
                                        @if ((int) $total->unvalued_count > 0)
                                            <span class="block text-xs text-amber-300">{{ $total->unvalued_count }} sin costo</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">{{ number_format((int) $total->movement_count) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-5 py-8 text-center text-zinc-500">No hay mermas en el período seleccionado.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-zinc-800 bg-zinc-900">
                <div class="border-b border-zinc-800 px-5 py-4">
                    <h2 class="text-lg font-semibold text-white">Detalle de movimientos</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[800px] text-left text-sm">
                        <thead class="bg-zinc-800/70 text-xs uppercase text-zinc-400">
                            <tr>
                                <th class="px-5 py-3 font-medium">Fecha</th>
                                <th class="px-5 py-3 font-medium">Insumo</th>
                                <th class="px-5 py-3 font-medium">Origen</th>
                                <th class="px-5 py-3 font-medium">Cantidad</th>
                                <th class="px-5 py-3 font-medium">Valor (S/)</th>
                                <th class="px-5 py-3 font-medium">Motivo</th>
                                <th class="px-5 py-3 font-medium">Registrado por</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-800">
                            @forelse ($movements as $movement)
                                @php($reclassified = $movement->type === 'sale')
                                <tr class="text-zinc-300">
                                    <td class="px-5 py-3">{{ ($reclassified ? $movement->reclassified_at : $movement->created_at)?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="px-5 py-3">{{ $movement->ingredient?->name ?? 'Insumo eliminado' }}</td>
                                    <td class="px-5 py-3">
                                        <span class="rounded-full px-2 py-1 text-xs {{ $reclassified ? 'bg-orange-500/10 text-orange-300' : 'bg-amber-500/10 text-amber-300' }}">
                                            {{ $reclassified ? 'Por anulación' : 'Manual' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3">{{ number_format(abs((float) $movement->quantity), 3) }} {{ $movement->unit }}</td>
                                    <td class="px-5 py-3">
                                        @if ($movement->unit_cost !== null)
                                            S/ {{ number_format(abs((float) $movement->quantity) * (float) $movement->unit_cost, 2) }}
                                        @else
                                            <span class="text-amber-300">Sin costo</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">{{ $reclassified ? $movement->reclassification_reason : $movement->notes }}</td>
                                    <td class="px-5 py-3">{{ ($reclassified ? $movement->reclassifiedBy : $movement->recordedBy)?->name ?? 'Usuario eliminado' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-5 py-8 text-center text-zinc-500">No hay movimientos de merma en el período seleccionado.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($movements->hasPages())
                    <div class="border-t border-zinc-800 p-4">{{ $movements->links() }}</div>
                @endif
            </section>

            <section class="overflow-hidden rounded-2xl border border-orange-900/50 bg-zinc-900">
                <div class="border-b border-zinc-800 px-5 py-4">
                    <h2 class="text-lg font-semibold text-white">Ajustes negativos por usuario</h2>
                    <p class="mt-1 text-sm text-zinc-400">Variaciones manuales negativas, separadas de las mermas registradas.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-zinc-800/70 text-xs uppercase text-zinc-400">
                            <tr>
                                <th class="px-5 py-3 font-medium">Usuario</th>
                                <th class="px-5 py-3 font-medium">Cantidad ajustada</th>
                                <th class="px-5 py-3 font-medium">Unidad</th>
                                <th class="px-5 py-3 font-medium">Valor (S/)</th>
                                <th class="px-5 py-3 font-medium">Movimientos</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-800">
                            @forelse ($negativeAdjustmentsByUser as $total)
                                <tr class="text-zinc-300">
                                    <td class="px-5 py-3">{{ $total->user_name }}</td>
                                    <td class="px-5 py-3">{{ number_format((float) $total->total_quantity, 3) }}</td>
                                    <td class="px-5 py-3">{{ $total->unit }}</td>
                                    <td class="px-5 py-3">
                                        {{ number_format((float) $total->total_value, 2) }}
                                        @if ((int) $total->unvalued_count > 0)
                                            <span class="block text-xs text-amber-300">{{ $total->unvalued_count }} sin costo</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">{{ number_format((int) $total->movement_count) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-8 text-center text-zinc-500">No hay ajustes negativos en el período seleccionado.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($negativeAdjustmentsByUser->isNotEmpty())
                    <div class="border-t border-zinc-800 px-5 py-4">
                        <h3 class="font-medium text-white">Detalle</h3>
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full min-w-[800px] text-left text-sm">
                                <thead class="text-xs uppercase text-zinc-500">
                                    <tr>
                                        <th class="py-2 font-medium">Fecha</th>
                                        <th class="py-2 font-medium">Insumo</th>
                                        <th class="py-2 font-medium">Cantidad</th>
                                        <th class="py-2 font-medium">Valor (S/)</th>
                                        <th class="py-2 font-medium">Motivo</th>
                                        <th class="py-2 font-medium">Usuario</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-800">
                                    @foreach ($negativeAdjustments as $movement)
                                        <tr class="text-zinc-300">
                                            <td class="py-3">{{ $movement->created_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                            <td class="py-3">{{ $movement->ingredient?->name ?? 'Insumo eliminado' }}</td>
                                            <td class="py-3">{{ number_format(abs((float) $movement->quantity), 3) }} {{ $movement->unit }}</td>
                                            <td class="py-3">
                                                @if ($movement->unit_cost !== null)
                                                    S/ {{ number_format(abs((float) $movement->quantity) * (float) $movement->unit_cost, 2) }}
                                                @else
                                                    <span class="text-amber-300">Sin costo</span>
                                                @endif
                                            </td>
                                            <td class="py-3">{{ $movement->notes }}</td>
                                            <td class="py-3">{{ $movement->recordedBy?->name ?? 'Usuario eliminado' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($negativeAdjustments->hasPages())
                            <div class="mt-4">{{ $negativeAdjustments->links() }}</div>
                        @endif
                    </div>
                @endif
            </section>
        </div>
    </flux:main>
</x-layouts.app.sidebar>
