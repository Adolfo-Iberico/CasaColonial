<div class="w-full py-8 px-4 sm:px-6 lg:px-8" x-data="orderTable()">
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

    <!-- Tabla de Pedidos -->
 <div class="w-full bg-zinc-900 rounded-xl shadow-2xl overflow-hidden p-6 border border-zinc-800">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white" data-flux-component="heading">
                Lista de Ordenes a Mesa
            </h1>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-zinc-800">
                    <tr>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">#</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Cliente</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Mesa</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Plato</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Estado</th>
                        @if (auth()->user()->hasPermission('dashboard.financials'))
                            <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Total</th>
                            <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Método de pago</th>
                        @endif
                        @if (auth()->user()->hasPermission('orders.update') || auth()->user()->hasPermission('orders.delete'))
                            <th class="px-4 py-3 text-right text-sm font-medium text-zinc-300 uppercase">Acciones</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800">
                    @foreach ($orders as $order)
                        <tr>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $loop->iteration }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $order->customer?->name ?? '—' }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $order->table?->nro_mesas ?? '—' }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $order->nombre_plato }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">
                                {{ $order->statusLabel() }}
                                @if ($order->status === 'cancelled' && $order->cancellation_reason)
                                    <span class="mt-1 block text-xs text-zinc-500">{{ $order->cancellation_reason }}</span>
                                @elseif (in_array($order->status, ['courtesy', 'uncollectible'], true) && $order->closure_reason)
                                    <span class="mt-1 block text-xs text-zinc-500">{{ $order->closure_reason }}</span>
                                <span class="mt-1 block text-xs text-amber-400">
                                    Saldo castigado: ${{ number_format((float) $order->written_off_amount, 2) }}
                                </span>
                                    <span class="mt-1 block text-xs text-zinc-500">
                                        Cerrada por {{ $order->closedWithoutPaymentBy?->name ?? 'usuario eliminado' }}
                                        @if ($order->closed_without_payment_at)
                                            · {{ $order->closed_without_payment_at->format('d/m/Y H:i') }}
                                        @endif
                                    </span>
                                @endif
                            </td>
                            @if (auth()->user()->hasPermission('dashboard.financials'))
                                <td class="px-4 py-4 text-sm text-zinc-300">{{ $order->total }}</td>
                                <td class="px-4 py-4 text-sm text-zinc-300">{{ $order->metodo_pago }}</td>
                            @endif
                            @if (auth()->user()->hasPermission('orders.update') || auth()->user()->hasPermission('orders.delete'))
                                <td class="px-4 py-4 text-sm text-right">
                                <!-- Botón Editar -->
                                @if (auth()->user()->hasPermission('orders.update') && ! in_array($order->status, ['courtesy', 'uncollectible'], true))
                                    <button
                                        @click="openModal({{ $order->id }}, {{ $order->customer_id }}, {{ $order->table_id }}, @js($order->nombre_plato), {{ $order->total }}, @js($order->metodo_pago))"
                                        class="text-blue-500 hover:text-blue-400 mr-3">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20"
                                        fill="currentColor">
                                        <path
                                            d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z" />
                                    </svg>
                                    </button>
                                @endif

                                <!-- Botón Eliminar -->
                                @if (
                                    auth()->user()->hasPermission('orders.delete')
                                    && ! in_array($order->status, \App\Models\Order::CLOSED_STATUSES, true)
                                    && $order->status !== 'served'
                                    && $order->payments->isEmpty()
                                )
                                    <button onclick="confirmCancel({{ $order->id }})"
                                        class="text-red-500 hover:text-red-400" aria-label="Anular orden">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20"
                                        fill="currentColor">
                                        <path fill-rule="evenodd"
                                            d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z"
                                            clip-rule="evenodd" />
                                    </svg>
                                    </button>

                                <!-- Formulario Eliminar (oculto) -->
                                <form id="delete-form-{{ $order->id }}"
                                    action="{{ route('admin.orden.destroy', $order->id) }}" method="POST"
                                    class="hidden">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="reason">
                                </form>
                                @endif
                                @if (
                                    auth()->user()->isAdmin()
                                    && $order->status === 'served'
                                    && $order->balanceDue() > 0
                                )
                                    <details class="mt-2 text-left">
                                        <summary class="cursor-pointer text-amber-400 hover:text-amber-300">
                                            Cerrar saldo pendiente (${{ number_format($order->balanceDue(), 2) }})
                                        </summary>
                                        <form action="{{ route('admin.orden.close-without-payment', $order) }}" method="POST" class="mt-2 space-y-2">
                                            @csrf
                                            <select name="closure_type" required class="w-full rounded bg-zinc-800 px-2 py-1 text-xs text-white">
                                                <option value="uncollectible">Cuenta incobrable</option>
                                                <option value="courtesy">Cortesía</option>
                                            </select>
                                            <input name="reason" required maxlength="255" placeholder="Motivo obligatorio"
                                                class="w-full rounded bg-zinc-800 px-2 py-1 text-xs text-white">
                                            <button type="submit" class="rounded bg-amber-600 px-2 py-1 text-xs text-white hover:bg-amber-500">
                                                Confirmar cierre
                                            </button>
                                        </form>
                                    </details>
                                @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Paginación -->
        @if ($orders->hasPages())
            <div class="mt-6">
                {{ $orders->links() }}
            </div>
        @endif
    </div>

    @if (auth()->user()->hasPermission('orders.update'))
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
                    class="inline-block align-bottom bg-zinc-900 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full bbuy bbuy-zinc-800">
                    <form :action="'{{ route('admin.orden.index') }}/' + currentId" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="px-8 py-8">
                            <h3 class="text-xl font-semibold text-white mb-6">Editar Orden</h3>

                            <!-- Campo Cliente ID -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Cliente</label>
                                <input type="number" x-model="currentCustomerId" name="customer_id"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required>
                            </div>

                            <!-- Campo mesas -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Mesas</label>
                                <input type="number" x-model="currentTableId" name="table_id"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required>
                            </div>

                            <!-- Campo nombre_plato -->
                            <div class="mb-6">  
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Nombre del Plato</label>
                                <input type="text" x-model="currentDishName" name="nombre_plato"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required>
                            </div>

                            <!-- Campo Total -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Total</label>
                                <input type="number" x-model="currentTotal" name="total"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required step="0.01" placeholder="Ej: 150.00">
                            </div>
                            <!-- Campo metodo_pago -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">
                                    Método de Pago
                                </label>
                                <select x-model="currentPaymentMethod" name="metodo_pago"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required>
                                    <option value="Efectivo">Efectivo</option>
                                    <option value="Tarjeta">Tarjeta</option>
                                    <option value="Transferencia">Transferencia</option>
                                </select>  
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
    @endif
</div>

<script>
    function confirmCancel(id) {
        Swal.fire({
            title: '¿Anular orden?',
            input: 'text',
            inputLabel: 'Motivo de anulación',
            inputPlaceholder: 'Escribe el motivo',
            inputAttributes: { maxlength: 255, required: true },
            inputValidator: (value) => !value?.trim() ? 'Indica el motivo de anulación.' : undefined,
            text: 'Se revertirá el consumo de inventario y se conservará el historial.',
            icon: 'warning',
            background: '#18181b',
            color: '#f4f4f5',
            iconColor: '#ef4444',
            confirmButtonColor: '#3b82f6',
            cancelButtonColor: '#6b7280',
            showCancelButton: true,
            confirmButtonText: 'Sí, anular',
            cancelButtonText: 'Cancelar',
            customClass: {
                popup: 'rounded-lg shadow-lg'
            }
        }).then((result) => {
            if (result.isConfirmed) {
                const form = document.getElementById('delete-form-' + id);
                form.querySelector('[name="reason"]').value = result.value.trim();
                form.submit();
            }
        });
    }

    // Componente Alpine.js para la tabla de pedidos
    function orderTable() {
        return {
            isOpen: false,
            currentId: null,
            currentCustomerId: '',
            currentTableId: '',
            currentDishName: '',
            currentTotal: '',
            currentPaymentMethod: '',


            openModal(id, customerId, tableId, dishName, total, paymentMethod) {
                this.currentId = id;
                this.currentCustomerId = customerId;
                this.currentTableId = tableId;
                this.currentDishName = dishName;
                this.currentTotal = total;
                this.currentPaymentMethod = paymentMethod;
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