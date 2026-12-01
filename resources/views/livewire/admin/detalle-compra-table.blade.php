<div class="w-full py-8 px-4 sm:px-6 lg:px-8" x-data="detailTable()">
    <!-- Notificaciones -->
    @if (session('success'))
        <script>
            Swal.fire({
                icon: "success",
                title: "¡Éxito!",
                text: "{{ session('success') }}",
                background: '#18181b',
                color: '#f4f4f5',
                iconColor: '#22c55e',
                confirmButtonColor: '#3b82f6',
                customClass: {
                    popup: 'rounded-lg shadow-lg'
                }
            });
        </script>
    @endif

    @if ($errors->any())
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                html: '<ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>',
                background: '#18181b',
                color: '#f4f4f5',
                iconColor: '#ef4444',
                confirmButtonColor: '#3b82f6',
                customClass: {
                    popup: 'rounded-lg shadow-lg text-left'
                }
            });
        </script>
    @endif

    <!-- Tabla de Detalles de Compra -->
    <div class="w-full bg-zinc-900 rounded-xl shadow-2xl overflow-hidden p-6 border border-zinc-800">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">
                Lista de Detalles de Compra
            </h1>
            <a href="{{ route('admin.detalles.export-pdf') }}" 
                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                Exportar PDF
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-zinc-800">
                    <tr>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">#</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">ID Compra</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Detalle / insumo</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Cantidad</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Precio Unitario</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Subtotal</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Fecha</th>
                        <th class="px-4 py-3 text-right text-sm font-medium text-zinc-300 uppercase">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800">
                    @foreach ($details as $detail)
                        <tr>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $loop->iteration }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $detail->buy_id }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">
                                <span class="block">{{ $detail->name }}</span>
                                @if ($detail->ingredient)
                                    <span class="mt-1 block text-xs text-emerald-300">Inventario: {{ $detail->ingredient->name }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ rtrim(rtrim(number_format((float) $detail->cantidad, 3, '.', ''), '0'), '.') }} {{ $detail->unit }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">
                                S/ {{ number_format($detail->precio_unitario, 2) }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">S/ {{ number_format($detail->subtotal, 2) }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $detail->created_at?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-4 py-4 text-sm text-right">
                                <!-- Botón Editar -->
                                <button
                                    @click="openModal({{ $detail->id }}, {{ $detail->buy_id }}, @js($detail->name), {{ $detail->cantidad }}, {{ $detail->precio_unitario }}, '{{ $detail->subtotal }}', {{ $detail->ingredient_id ?? 'null' }}, @js($detail->unit))"
                                    class="text-blue-500 hover:text-blue-400 mr-3">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20"
                                        fill="currentColor">
                                        <path
                                            d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z" />
                                    </svg>
                                </button>

                                <!-- Botón Eliminar -->
                                <button onclick="confirmDelete({{ $detail->id }})"
                                    class="text-red-500 hover:text-red-400">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20"
                                        fill="currentColor">
                                        <path fill-rule="evenodd"
                                            d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>

                                <!-- Formulario Eliminar (oculto) -->
                                <form id="delete-form-{{ $detail->id }}"
                                    action="{{ route('admin.detalle.destroy', $detail->id) }}" method="POST"
                                    class="hidden">
                                    @csrf
                                    @method('DELETE')
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Paginación -->
        @if ($details->hasPages())
            <div class="mt-6">
                {{ $details->links() }}
            </div>
        @endif
    </div>

    <template x-teleport="body">
        <div x-show="isOpen" x-cloak x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
            x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <!-- Fondo oscuro -->
                <div class="fixed inset-0 transition-opacity" aria-hidden="true">
                    <div class="absolute inset-0 bg-black opacity-75" @click="closeModal"></div>
                </div>

                <!-- Contenido del Modal -->
                <div
                    class="inline-block align-bottom bg-zinc-900 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full">
                    <form :action="'{{ route('admin.detalle.index') }}/' + currentId" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="px-8 py-8">
                            <h3 class="text-xl font-semibold text-white mb-6">Editar Detalle de Compra</h3>

                            <!-- Campo compra -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Compra</label>
                                <select x-model="currentBuyId" name="buy_id"
                                    class="w-full px-4 py-3 bg-zinc-800 border border-zinc-700 rounded-lg text-white" required>
                                    @foreach ($buy as $purchase)
                                        <option value="{{ $purchase->id }}">Compra #{{ $purchase->id }} · {{ $purchase->date }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Vincular al inventario (opcional)</label>
                                <select x-model="currentIngredientId" name="ingredient_id"
                                    class="w-full px-4 py-3 bg-zinc-800 border border-zinc-700 rounded-lg text-white">
                                    <option value="">No actualizar inventario</option>
                                    @foreach ($ingredients as $ingredient)
                                        <option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->base_unit }})</option>
                                    @endforeach
                                </select>
                            </div>
                            {{-- campo descripción --}}
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Descripción</label>
                                <input type="text" name="name" id="name" x-model="currentName"
                                    class="w-full px-4 py-3 bg-zinc-800 border border-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                    required>
                            </div>

                            <!-- Campo Cantidad -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Cantidad</label>
                                <div class="grid grid-cols-[1fr_auto] gap-2">
                                    <input type="number" min="0.001" step="0.001" x-model="currentQuantity" name="cantidad"
                                        class="w-full px-4 py-3 bg-zinc-800 border border-zinc-700 rounded-lg text-white" required>
                                    <select x-model="currentUnit" name="unit" class="rounded-lg border border-zinc-700 bg-zinc-800 px-3 text-white">
                                        @foreach ($units as $value => $label)
                                            <option value="{{ $value }}">{{ $value }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <!-- Campo Precio Unitario -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Precio Unitario</label>
                                <input type="number" step="0.01" x-model="currentUnitPrice" name="precio_unitario"
                                    class="w-full px-4 py-3 bg-zinc-800 border border-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                    required>
                            </div>

                            <!-- Campo Subtotal -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Subtotal</label>
                                <input type="number" step="0.01" x-model="currentSubtotal" name="subtotal"
                                    class="w-full px-4 py-3 bg-zinc-800 border border-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                    required>
                            </div>
                        </div>

                        <div class="px-8 py-4 bg-zinc-800 flex justify-end space-x-4">
                            <button type="button" @click="closeModal" class="px-6 py-3 text-zinc-300 hover:text-white">
                                Cancelar
                            </button>
                            <button type="submit"
                                class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                Guardar Cambios
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
    // Función para confirmar eliminación
    function confirmDelete(id) {
        Swal.fire({
            title: '¿Eliminar detalle de compra?',
            text: "¡No podrás revertir esto!",
            icon: 'warning',
            background: '#18181b',
            color: '#f4f4f5',
            iconColor: '#ef4444',
            confirmButtonColor: '#3b82f6',
            cancelButtonColor: '#6b7280',
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
            customClass: {
                popup: 'rounded-lg shadow-lg'
            }
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('delete-form-' + id).submit();
            }
        });
    }

    // Componente Alpine.js para la tabla de detalles
    function detailTable() {
        return {
            isOpen: false,
            currentId: null,
            currentBuyId: '',
            currentIngredientId: '',
            currentQuantity: '',
            currentUnitPrice: '',
            currentSubtotal: '',
            currentUnit: 'kg',

            openModal(id, buyId, name, quantity, unitPrice, subtotal, ingredientId, unit) {
                this.currentId = id;
                this.currentBuyId = buyId;
                this.currentIngredientId = ingredientId ?? '';
                this.currentName = name;
                this.currentQuantity = quantity;
                this.currentUnitPrice = unitPrice;
                this.currentSubtotal = subtotal;
                this.currentUnit = unit ?? 'kg';
                this.isOpen = true;
                document.body.classList.add('overflow-hidden');
            },

            closeModal() {
                this.isOpen = false;
                document.body.classList.remove('overflow-hidden');
            }
        }
    }
</script>
