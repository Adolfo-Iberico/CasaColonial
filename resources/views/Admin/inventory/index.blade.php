<x-layouts.app.sidebar title="Inventario">
    <flux:main>
        <div class="space-y-6 p-4 md:p-6">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-medium uppercase tracking-[0.2em] text-indigo-400">Producción y abastecimiento</p>
                    <h1 class="mt-2 text-3xl font-bold text-white">Inventario de insumos</h1>
                    <p class="mt-1 text-sm text-zinc-400">Controla existencias, mínimos y movimientos ligados a compras y recetas.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if (auth()->user()->hasPermission('inventory.waste.report'))
                        <a href="{{ route('admin.inventory.waste-report') }}" class="rounded-lg border border-amber-500/30 px-4 py-2 text-sm text-amber-200 transition hover:bg-amber-500/10">
                            Reporte de mermas
                        </a>
                    @endif
                    @if (auth()->user()->hasPermission('recipes.view'))
                        <a href="{{ route('admin.recipes.index') }}" class="rounded-lg border border-zinc-700 px-4 py-2 text-sm text-zinc-200 transition hover:bg-zinc-800">
                            Ver recetas
                        </a>
                    @endif
                </div>
            </header>

            @if (session('success'))
                <div role="status" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ $errors->first() }}</div>
            @endif

            @if ($lowStockIngredients->isNotEmpty())
                <section role="alert" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-5">
                    <h2 class="font-semibold text-amber-100">
                        Atención: {{ $lowStockIngredients->count() }}
                        {{ $lowStockIngredients->count() === 1 ? 'insumo requiere' : 'insumos requieren' }} reposición
                    </h2>
                    <p class="mt-1 text-sm text-amber-200/80">
                        {{ $lowStockIngredients->pluck('name')->join(', ') }}
                    </p>
                </section>
            @endif

            <div class="grid items-start gap-6 xl:grid-cols-3">
                @if (auth()->user()->hasPermission('inventory.manage'))
                    <section class="rounded-2xl border border-zinc-800 bg-zinc-900 p-6 shadow-lg">
                        <h2 class="text-lg font-semibold text-white">Agregar insumo</h2>
                        <p class="mt-1 text-sm text-zinc-400">El stock se administra en kg, L o unidades.</p>
                        <form action="{{ route('admin.inventory.ingredients.store') }}" method="POST" class="mt-5 space-y-4">
                            @csrf
                            <div>
                                <label for="ingredient-name" class="mb-1 block text-sm text-zinc-300">Nombre</label>
                                <input id="ingredient-name" name="name" value="{{ old('name') }}" required maxlength="255"
                                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-white">
                            </div>
                            <div>
                                <label for="base-unit" class="mb-1 block text-sm text-zinc-300">Unidad base del inventario</label>
                                <select id="base-unit" name="base_unit" required
                                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-white">
                                    @foreach ($baseUnits as $value => $label)
                                        <option value="{{ $value }}" @selected(old('base_unit') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="initial-stock" class="mb-1 block text-sm text-zinc-300">Stock inicial</label>
                                    <input id="initial-stock" name="initial_stock" type="number" min="0" step="0.001" value="{{ old('initial_stock', '0') }}"
                                        class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-white">
                                </div>
                                <div>
                                    <label for="minimum-stock" class="mb-1 block text-sm text-zinc-300">Stock mínimo</label>
                                    <input id="minimum-stock" name="minimum_stock" type="number" min="0" step="0.001" value="{{ old('minimum_stock', '0') }}" required
                                        class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-white">
                                </div>
                            </div>
                            <button type="submit" class="w-full rounded-lg bg-indigo-600 px-4 py-3 font-medium text-white transition hover:bg-indigo-500">
                                Registrar insumo
                            </button>
                        </form>
                    </section>
                @endif

                <section @class([
                    'space-y-4',
                    'xl:col-span-2' => auth()->user()->hasPermission('inventory.manage'),
                    'xl:col-span-3' => ! auth()->user()->hasPermission('inventory.manage'),
                ])>
                    <header class="flex items-center justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-white">Existencias</h2>
                            <p class="mt-1 text-sm text-zinc-400">{{ $ingredients->total() }} insumos registrados</p>
                        </div>
                        <span class="rounded-full bg-zinc-800 px-3 py-1 text-xs text-zinc-300">Unidad base: kg / L / unidad</span>
                    </header>

                    @forelse ($ingredients as $ingredient)
                        <article @class([
                            'rounded-2xl border bg-zinc-900 p-5 shadow-lg',
                            'border-amber-500/40' => $ingredient->isLowStock(),
                            'border-zinc-800' => ! $ingredient->isLowStock(),
                        ])>
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 class="font-semibold text-white">{{ $ingredient->name }}</h3>
                                    <p class="mt-1 text-sm text-zinc-400">
                                        Stock: <span class="font-semibold text-white">{{ number_format((float) $ingredient->stock_quantity, 3) }} {{ $ingredient->base_unit === 'unit' ? 'unidades' : $ingredient->base_unit }}</span>
                                        <span class="mx-1 text-zinc-600">·</span>
                                        Mínimo: {{ number_format((float) $ingredient->minimum_stock, 3) }} {{ $ingredient->base_unit === 'unit' ? 'unidades' : $ingredient->base_unit }}
                                    </p>
                                </div>
                                @if ($ingredient->isLowStock())
                                    <span class="rounded-full bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-200">Stock bajo</span>
                                @else
                                    <span class="rounded-full bg-emerald-500/10 px-3 py-1 text-xs font-semibold text-emerald-200">Disponible</span>
                                @endif
                            </div>

                            @if (
                                auth()->user()->hasPermission('inventory.manage')
                                || auth()->user()->hasPermission('inventory.adjust')
                                || auth()->user()->hasPermission('inventory.waste')
                            )
                                <details class="mt-4 border-t border-zinc-800 pt-4">
                                    <summary class="cursor-pointer text-sm font-medium text-indigo-300">Acciones de inventario</summary>
                                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                                        @if (auth()->user()->hasPermission('inventory.manage'))
                                            <form action="{{ route('admin.inventory.ingredients.update', $ingredient) }}" method="POST" class="space-y-3">
                                                @csrf
                                                @method('PUT')
                                                <div>
                                                    <label for="name-{{ $ingredient->id }}" class="mb-1 block text-xs text-zinc-400">Nombre del insumo</label>
                                                    <input id="name-{{ $ingredient->id }}" name="name" value="{{ $ingredient->name }}" required maxlength="255"
                                                        class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                                                </div>
                                                <div>
                                                    <label for="minimum-{{ $ingredient->id }}" class="mb-1 block text-xs text-zinc-400">Stock mínimo ({{ $ingredient->base_unit === 'unit' ? 'unidades' : $ingredient->base_unit }})</label>
                                                    <input id="minimum-{{ $ingredient->id }}" name="minimum_stock" type="number" min="0" step="0.001" value="{{ $ingredient->minimum_stock }}" required
                                                        class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                                                </div>
                                                <button class="rounded-lg border border-zinc-700 px-3 py-2 text-sm text-zinc-200 hover:bg-zinc-800">Guardar cambios</button>
                                            </form>
                                        @endif

                                        @if (auth()->user()->hasPermission('inventory.adjust'))
                                            <form action="{{ route('admin.inventory.ingredients.adjustments.store', $ingredient) }}" method="POST" class="space-y-3">
                                                @csrf
                                                <p class="text-sm font-medium text-zinc-200">Ajuste autorizado</p>
                                                <div class="grid grid-cols-[1fr_auto] gap-2">
                                                    <input name="quantity" type="number" step="0.001" required placeholder="+2 o -0.5"
                                                        class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                                                    <select name="unit" required class="rounded-lg border border-zinc-700 bg-zinc-800 px-2 py-2 text-sm text-white">
                                                        @foreach ($units as $value => $label)
                                                            <option value="{{ $value }}" @selected($value === $ingredient->base_unit)>{{ $value }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <input name="notes" required maxlength="255" placeholder="Motivo del ajuste"
                                                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                                                <button class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-500">Registrar ajuste</button>
                                            </form>
                                        @endif

                                        @if (auth()->user()->hasPermission('inventory.waste'))
                                            <form action="{{ route('admin.inventory.ingredients.waste.store', $ingredient) }}" method="POST" class="space-y-3">
                                                @csrf
                                                <p class="text-sm font-medium text-zinc-200">Registrar merma</p>
                                                <div class="grid grid-cols-[1fr_auto] gap-2">
                                                    <input name="quantity" type="number" min="0.001" step="0.001" required placeholder="Cantidad perdida"
                                                        class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                                                    <select name="unit" required class="rounded-lg border border-zinc-700 bg-zinc-800 px-2 py-2 text-sm text-white">
                                                        @foreach ($units as $value => $label)
                                                            <option value="{{ $value }}" @selected($value === $ingredient->base_unit)>{{ $value }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <input name="notes" required maxlength="255" placeholder="Motivo de la merma"
                                                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                                                <button class="rounded-lg border border-amber-500/30 px-3 py-2 text-sm font-medium text-amber-200 hover:bg-amber-500/10">Guardar merma</button>
                                            </form>
                                        @endif
                                    </div>
                                </details>
                            @endif
                        </article>
                    @empty
                        <div class="rounded-2xl border border-dashed border-zinc-700 p-10 text-center text-sm text-zinc-400">
                            Aún no hay insumos. Registra ingredientes para controlar existencias y recetas.
                        </div>
                    @endforelse

                    @if ($ingredients->hasPages())
                        <div>{{ $ingredients->links() }}</div>
                    @endif
                </section>
            </div>
        </div>
    </flux:main>
</x-layouts.app.sidebar>
