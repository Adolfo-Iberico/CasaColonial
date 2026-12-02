<x-layouts.app.sidebar title="Costo y margen de recetas">
    <flux:main>
        <div class="space-y-6 p-4 md:p-6">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-medium uppercase tracking-[0.2em] text-indigo-400">Análisis financiero</p>
                    <h1 class="mt-2 text-3xl font-bold text-white">Costo y margen por producto</h1>
                    <p class="mt-1 max-w-3xl text-sm text-zinc-400">
                        El margen compara el costo promedio de los insumos con el precio de venta sin IGV cuando PRICES_INCLUDE_IGV está activo. No incluye mano de obra ni gastos operativos.
                    </p>
                </div>
                <a href="{{ route('admin.recipes.index') }}" class="rounded-lg border border-zinc-700 px-4 py-2 text-sm text-zinc-200 transition hover:bg-zinc-800">
                    Volver a recetas
                </a>
            </header>

            <div class="overflow-x-auto rounded-2xl border border-zinc-800 bg-zinc-900">
                <table class="min-w-full divide-y divide-zinc-800">
                    <thead class="bg-zinc-950/50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-zinc-400">Producto</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-zinc-400">Precio publicado</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-zinc-400">Venta neta sin IGV</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-zinc-400">Costo receta</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-zinc-400">Margen bruto</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-zinc-400">Margen %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-800">
                        @forelse ($rows as $row)
                            <tr>
                                <td class="px-4 py-4">
                                    <p class="font-medium text-white">{{ $row['product']->name }}</p>
                                    <p class="mt-1 text-xs text-zinc-500">{{ $row['product']->category ?: 'Sin categoría' }}</p>
                                    @if ($row['unknown_ingredients'])
                                        <p class="mt-2 text-xs text-amber-300">
                                            Sin costo registrado: {{ implode(', ', $row['unknown_ingredients']) }}
                                        </p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-zinc-300">S/ {{ number_format((float) $row['product']->price, 2) }}</td>
                                <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-zinc-300">S/ {{ number_format($row['net_sale_price'], 2) }}</td>
                                <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-zinc-300">
                                    {{ $row['recipe_cost'] === null ? 'No valorizado' : 'S/ '.number_format($row['recipe_cost'], 2) }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-zinc-300">
                                    {{ $row['gross_margin'] === null ? '—' : 'S/ '.number_format($row['gross_margin'], 2) }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-zinc-300">
                                    {{ $row['margin_percent'] === null ? '—' : number_format($row['margin_percent'], 2).'%' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-sm text-zinc-400">
                                    No hay productos activos con receta para calcular.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </flux:main>
</x-layouts.app.sidebar>
