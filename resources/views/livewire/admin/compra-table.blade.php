<div class="w-full py-8 px-4 sm:px-6 lg:px-8" x-data="buyTable()">
    <!-- Notificaciones (se mantienen igual) -->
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
                Lista de Compras
            </h1>
            <a href="{{ route('admin.compra.export-pdf') }}"
                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                Exportar PDF
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-zinc-800">
                    <tr>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">#</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Usuario</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Proveedor</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Total</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">Fecha</th>
                        <th class="px-4 py-3 text-left text-sm font-medium text-zinc-300 uppercase">IGV recuperable</th>
                        <th class="px-4 py-3 text-right text-sm font-medium text-zinc-300 uppercase">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800">
                    @foreach ($buys as $buy)
                        <tr>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $loop->iteration }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $buy->user->name }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $buy->supplier->razonsocial }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">S/ {{ number_format($buy->total, 2) }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ \Carbon\Carbon::parse($buy->date)->format('d/m/Y') }}</td>
                            <td class="px-4 py-4 text-sm text-zinc-300">{{ $buy->igv_recuperable ? 'Sí' : 'No' }}</td>
                            <td class="px-4 py-4 text-sm text-right">
                                <!-- Botón Editar -->
                                <button
                                    @click="openModal({{ $buy->id }}, {{ $buy->user_id }}, {{ $buy->supplier_id }}, {{ $buy->total }}, '{{ $buy->date }}', @js($buy->igv_recuperable))"
                                    class="text-blue-500 hover:text-blue-400 mr-3">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20"
                                        fill="currentColor">
                                        <path
                                            d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z" />
                                    </svg>
                                </button>

                                <!-- Botón Eliminar -->
                                <button onclick="confirmDelete({{ $buy->id }})"
                                    class="text-red-500 hover:text-red-400">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20"
                                        fill="currentColor">
                                        <path fill-rule="evenodd"
                                            d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>

                                <!-- Formulario Eliminar (oculto) -->
                                <form id="delete-form-{{ $buy->id }}"
                                    action="{{ route('admin.compra.destroy', $buy->id) }}" method="POST"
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
        @if ($buys->hasPages())
            <div class="mt-6">
                {{ $buys->links() }}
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
                    class="inline-block align-bottom bg-zinc-900 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full bbuy bbuy-zinc-800">
                    <form :action="'{{ route('admin.compra.index') }}/' + currentId" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="px-8 py-8">
                            <h3 class="text-xl font-semibold text-white mb-6">Editar Pedido</h3>

                            <!-- Campo ID Usuario -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">ID Usuario</label>
                                <input type="number" x-model="currentUserId" name="user_id"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required>
                            </div>

                            <!-- Campo ID Proveedor -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">ID Proveedor</label>
                                <input type="number" x-model="currentSupplierId" name="supplier_id"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required>
                            </div>

                            <!-- Campo Total -->
                            <div class="mb-6">  
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Total</label>
                                <input type="number" step="0.01" x-model="currentTotal" name="total"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required>
                            </div>

                            <!-- Campo Fecha -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-zinc-300 mb-2">Fecha</label>
                                <input type="date" x-model="currentDate" name="date"
                                    class="w-full px-4 py-3 bg-zinc-800 bbuy bbuy-zinc-700 rounded-lg text-white focus:ring-2 focus:ring-blue-500 focus:bbuy-blue-500"
                                    required>
                            </div>

                            <div class="mb-6 rounded-lg border border-zinc-800 p-4">
                                <input type="hidden" name="igv_recuperable" value="0">
                                <label class="flex items-start gap-3 text-sm text-zinc-200">
                                    <input type="checkbox" name="igv_recuperable" value="1" x-model="currentIgvRecoverable"
                                        class="mt-1 rounded border-zinc-600 bg-zinc-800 text-indigo-500">
                                    <span>
                                        IGV recuperable
                                        <span class="mt-1 block text-xs text-zinc-500">Solo para factura válida con derecho a crédito fiscal. No se puede cambiar si hubo consumos o mermas posteriores.</span>
                                    </span>
                                </label>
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
            title: '¿Eliminar pedido?',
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

    // Componente Alpine.js para la tabla de pedidos
    function buyTable() {
        return {
            isOpen: false,
            currentId: null,
            currentUserId: '',
            currentSupplierId: '',
            currentTotal: '',
            currentDate: '',
            currentIgvRecoverable: false,

            openModal(id, userId, supplierId, total, date, igvRecoverable) {
                this.currentId = id;
                this.currentUserId = userId;
                this.currentSupplierId = supplierId;
                this.currentTotal = total;
                this.currentDate = date;
                this.currentIgvRecoverable = igvRecoverable;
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