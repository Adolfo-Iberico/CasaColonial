<x-layouts.app.sidebar title="Recetas">
    <flux:main>
        <div class="space-y-6 p-4 md:p-6">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-medium uppercase tracking-[0.2em] text-indigo-400">Producción</p>
                    <h1 class="mt-2 text-3xl font-bold text-white">Recetas y escandallos</h1>
                    <p class="mt-1 text-sm text-zinc-400">Define cuánto insumo consume cada producto vendido.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if (auth()->user()->hasPermission('recipes.costs.view'))
                        <a href="{{ route('admin.recipes.cost-report') }}" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-500">
                            Ver costo y margen
                        </a>
                    @endif
                    @if (auth()->user()->hasPermission('inventory.view'))
                        <a href="{{ route('admin.inventory.index') }}" class="rounded-lg border border-zinc-700 px-4 py-2 text-sm text-zinc-200 transition hover:bg-zinc-800">
                            Ver inventario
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

            @if ($productsWithoutRecipe->isNotEmpty())
                <section id="products-without-recipe" class="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-5">
                    <h2 class="font-semibold text-amber-200">Productos activos sin receta</h2>
                    <p class="mt-1 text-sm text-zinc-400">Las ventas de estos productos no descuentan insumos del inventario.</p>
                    <ul class="mt-3 flex flex-wrap gap-2">
                        @foreach ($productsWithoutRecipe as $product)
                            <li class="rounded-full border border-amber-500/20 bg-zinc-950/50 px-3 py-1 text-sm text-zinc-200">{{ $product->name }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <div class="grid gap-4 xl:grid-cols-2">
                @forelse ($products as $product)
                    <article class="rounded-2xl border border-zinc-800 bg-zinc-900 p-5 shadow-lg">
                        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-800 pb-4">
                            <div>
                                <h2 class="font-semibold text-white">{{ $product->name }}</h2>
                                <p class="mt-1 text-sm text-zinc-400">
                                    {{ $product->category ?: 'Sin categoría' }} · {{ $product->station === 'bar' ? 'Barra' : 'Cocina' }}
                                </p>
                            </div>
                            <span @class([
                                'rounded-full px-3 py-1 text-xs font-medium',
                                'bg-emerald-500/10 text-emerald-200' => $product->active,
                                'bg-zinc-700 text-zinc-300' => ! $product->active,
                            ])>{{ $product->active ? 'Disponible' : 'Inactivo' }}</span>
                        </header>

                        <div class="mt-4 space-y-2">
                            @forelse ($product->recipes as $recipe)
                                <div class="flex items-center justify-between gap-3 rounded-xl border border-zinc-800 bg-zinc-950/50 px-3 py-2">
                                    <span class="text-sm text-zinc-200">
                                        {{ $recipe->ingredient->name }}
                                        <span class="text-zinc-500">· {{ number_format((float) $recipe->quantity, 3) }} {{ $recipe->unit }}</span>
                                    </span>
                                    @if (auth()->user()->hasPermission('recipes.manage'))
                                        <form action="{{ route('admin.recipes.ingredients.destroy', [$product, $recipe]) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-xs font-medium text-red-300 hover:text-red-200">Quitar</button>
                                        </form>
                                    @endif
                                </div>
                            @empty
                                <p class="rounded-xl border border-dashed border-zinc-700 px-3 py-4 text-sm text-zinc-500">
                                    Sin receta: las ventas de este producto todavía no descuentan insumos.
                                </p>
                            @endforelse
                        </div>

                        @if (auth()->user()->hasPermission('recipes.manage') && $ingredients->isNotEmpty())
                            <form action="{{ route('admin.recipes.ingredients.store', $product) }}" method="POST" class="mt-4 grid gap-2 sm:grid-cols-[minmax(0,1fr)_8rem_7rem_auto]">
                                @csrf
                                <label class="sr-only" for="ingredient-{{ $product->id }}">Insumo</label>
                                <select id="ingredient-{{ $product->id }}" name="ingredient_id" required
                                    class="min-w-0 rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                                    <option value="">Selecciona un insumo</option>
                                    @foreach ($ingredients as $ingredient)
                                        <option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->base_unit }})</option>
                                    @endforeach
                                </select>
                                <label class="sr-only" for="quantity-{{ $product->id }}">Cantidad por producto</label>
                                <input id="quantity-{{ $product->id }}" name="quantity" type="number" min="0.001" step="0.001" required placeholder="Cantidad"
                                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                                <label class="sr-only" for="unit-{{ $product->id }}">Unidad de receta</label>
                                <select id="unit-{{ $product->id }}" name="unit" required
                                    class="rounded-lg border border-zinc-700 bg-zinc-800 px-2 py-2 text-sm text-white">
                                    @foreach ($units as $value => $label)
                                        <option value="{{ $value }}">{{ $value }}</option>
                                    @endforeach
                                </select>
                                <button class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-500">Guardar</button>
                            </form>
                        @elseif (auth()->user()->hasPermission('recipes.manage'))
                            <a href="{{ route('admin.inventory.index') }}" class="mt-4 inline-flex text-sm font-medium text-indigo-300 hover:text-indigo-200">
                                Registra insumos para configurar recetas
                            </a>
                        @endif
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-zinc-700 p-10 text-center text-sm text-zinc-400 xl:col-span-2">
                        Aún no hay productos en la carta. Registra productos antes de definir recetas.
                    </div>
                @endforelse
            </div>
        </div>
    </flux:main>
</x-layouts.app.sidebar>
