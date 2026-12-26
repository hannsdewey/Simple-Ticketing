<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from 'vue';

const requests = ref([]);
const loading = ref(true);
const submitting = ref(false);
const errorMessage = ref('');

// Activity Logs
const activeLogItem = ref(null);

function openHistoryModal(item) {
    activeLogItem.value = item;
}

function closeHistoryModal() {
    activeLogItem.value = null;
}

// Tracks which row ID is currently sending a PATCH request (so we can disable it while saving)
const savingId = ref(null);

// Tracks delete modal state and active row deletion
const pendingDeleteItem = ref(null);
const deletingId = ref(null);

// Slice 4 filter state
const filters = ref({
    q: '',
    branch: '',
    status: '',
});

const form = ref({
    title: '',
    branch: '',
    priority: 'medium',
    notes: '',
});

let searchTimeout = null;

async function fetchRequests() {
    loading.value = true;
    errorMessage.value = '';

    try {
        const params = new URLSearchParams();
        if (filters.value.q.trim()) params.set('q', filters.value.q.trim());
        if (filters.value.branch.trim()) params.set('branch', filters.value.branch.trim());
        if (filters.value.status) params.set('status', filters.value.status);

        const queryString = params.toString();
        const url = queryString ? `/api/requests?${queryString}` : '/api/requests';

        const res = await fetch(url);
        if (!res.ok) throw new Error('Failed to load requests');
        requests.value = await res.json();

        if (activeLogItem.value) {
            const refreshed = requests.value.find((row) => row.id === activeLogItem.value.id);
            activeLogItem.value = refreshed ?? null;
        }
    } catch (err) {
        errorMessage.value = err.message;
    } finally {
        loading.value = false;
    }
}

async function createRequest() {
    submitting.value = true;
    errorMessage.value = '';

    try {
        const res = await fetch('/api/requests', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify(form.value),
        });

        const data = await res.json();

        if (!res.ok) {
            errorMessage.value = data.message || 'Validation failed. Check your inputs.';
            return;
        }

        requests.value.unshift(data);
        form.value.title = '';
        form.value.branch = '';
        form.value.priority = 'medium';
        form.value.notes = '';
    } catch (err) {
        errorMessage.value = 'Network error while saving request.';
    } finally {
        submitting.value = false;
    }
}

function priorityBadgeClass(priority) {
    if (priority === 'high') return 'bg-red-100 text-red-700 border-red-200';
    if (priority === 'medium') return 'bg-amber-100 text-amber-800 border-amber-200';
    return 'bg-slate-100 text-slate-700 border-slate-200';
}

// Colors the <select> box based on the ticket's current status
function statusSelectClass(status) {
    if (status === 'open') return 'bg-blue-100 text-blue-800 border-blue-200';
    if (status === 'in_progress') return 'bg-yellow-100 text-yellow-800 border-yellow-200';
    if (status === 'resolved') return 'bg-green-100 text-green-800 border-yellow-200'.replace('border-yellow-200', 'border-green-200');
    if (status === 'closed') return 'bg-red-100 text-red-800 border-red-200';
    return 'bg-slate-100 text-slate-700 border-slate-200';
}

function formatStatusLabel(status) {
    const labels = {
        open: 'Open',
        in_progress: 'In Progress',
        resolved: 'Resolved',
        closed: 'Closed',
    };
    return labels[status] ?? status;
}

function formatTimestamp(value) {
    if (!value) return '';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

// Runs when the user picks a new status from the dropdown
async function updateRequestStatus(item, newStatus) {
    savingId.value = item.id;
    errorMessage.value = '';

    try {
        const res = await fetch(`/api/requests/${item.id}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify({ status: newStatus }),
        });

        const data = await res.json();
        if (!res.ok) throw new Error(data.message || 'Failed to update status');

        item.status = data.status;
        if (Array.isArray(data.logs)) {
            item.logs = data.logs;
        }
        if (activeLogItem.value?.id === item.id) {
            activeLogItem.value = item;
        }
    } catch (err) {
        errorMessage.value = err.message || 'Network error while updating status.';
        await fetchRequests();
    } finally {
        savingId.value = null;
    }
}

function openDeleteModal(item) {
    pendingDeleteItem.value = item;
}

function closeDeleteModal() {
    if (deletingId.value !== null) return;
    pendingDeleteItem.value = null;
}

async function confirmDelete() {
    const item = pendingDeleteItem.value;
    if (!item) return;

    deletingId.value = item.id;
    errorMessage.value = '';

    try {
        const res = await fetch(`/api/requests/${item.id}`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
            },
        });

        if (!res.ok) {
            const data = await res.json().catch(() => ({}));
            errorMessage.value = data.message || 'Failed to delete request.';
            return;
        }

        requests.value = requests.value.filter((req) => req.id !== item.id);
        if (activeLogItem.value?.id === item.id) {
            activeLogItem.value = null;
        }
        pendingDeleteItem.value = null;
    } catch (err) {
        errorMessage.value = 'Network error while deleting request.';
    } finally {
        deletingId.value = null;
    }
}

function resetFilters() {
    filters.value.q = '';
    filters.value.branch = '';
    filters.value.status = '';
}

function handleKeydown(event) {
    if (event.key !== 'Escape') return;

    // Close the history/log modal first if it is currently open
    if (activeLogItem.value) {
        closeHistoryModal();
        return;
    }

    // Otherwise close the delete modal, unless a delete request is still in flight
    if (pendingDeleteItem.value && deletingId.value === null) {
        closeDeleteModal();
    }
}

watch(
    filters,
    () => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            fetchRequests();
        }, 250);
    },
    { deep: true }
);

onMounted(() => {
    fetchRequests();
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    clearTimeout(searchTimeout);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div class="min-h-screen bg-slate-50 py-10 px-4 text-slate-800">
        <main class="max-w-4xl mx-auto">
            <!-- Header -->
            <header class="mb-6">
                <h1 class="text-2xl font-bold text-slate-900">Branch Service Requests</h1>
                <p class="text-sm text-slate-500">Log and track store IT and hardware tickets.</p>
            </header>

            <!-- Create Request Card -->
            <form
                @submit.prevent="createRequest"
                class="bg-white border border-slate-200 rounded-xl shadow-sm p-6 mb-8 space-y-4"
            >
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700 mb-1">Issue / Request Title</label>
                        <input
                            v-model="form.title"
                            type="text"
                            required
                            placeholder="e.g., Barcode printer offline"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Branch</label>
                        <input
                            v-model="form.branch"
                            type="text"
                            required
                            placeholder="e.g., Caloocan"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Priority</label>
                        <select
                            v-model="form.priority"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20"
                        >
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700 mb-1">Notes (optional)</label>
                        <input
                            v-model="form.notes"
                            type="text"
                            placeholder="Extra context, counter number, or troubleshooting tried..."
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20"
                        />
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800 disabled:opacity-50 cursor-pointer transition"
                    >
                        {{ submitting ? 'Saving...' : 'Submit Request' }}
                    </button>
                </div>
            </form>

            <!-- Delete Confirmation Modal -->
            <div
                v-if="pendingDeleteItem"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4"
                @click.self="closeDeleteModal"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="delete-modal-title"
                    class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-xl"
                >
                    <h2 id="delete-modal-title" class="text-lg font-bold text-slate-900">
                        Delete Service Request
                    </h2>
                    <p class="mt-2 text-sm text-slate-600">
                        Are you sure you want to permanently remove
                        <span class="font-mono font-semibold text-slate-900">{{ pendingDeleteItem.ticket_code }}</span>?
                    </p>

                    <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm">
                        <div class="font-medium text-slate-900">{{ pendingDeleteItem.title }}</div>
                        <div class="text-xs text-slate-500">Branch: {{ pendingDeleteItem.branch }}</div>
                    </div>

                    <div class="mt-6 flex justify-end gap-3">
                        <button
                            type="button"
                            :disabled="deletingId !== null"
                            @click="closeDeleteModal"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 cursor-pointer transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            :disabled="deletingId !== null"
                            @click="confirmDelete"
                            class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50 cursor-pointer transition"
                        >
                            {{ deletingId !== null ? 'Deleting...' : 'Delete Ticket' }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Feedback Messages -->
            <div v-if="errorMessage" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ errorMessage }}
            </div>

            <!-- Filter & Search Bar -->
            <section class="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-slate-600 mb-1">Search (Ticket, Title, Notes)</label>
                        <input
                            v-model="filters.q"
                            type="text"
                            placeholder="e.g., REQ-0001, scanner, USB..."
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Branch</label>
                        <input
                            v-model="filters.branch"
                            type="text"
                            placeholder="e.g., Caloocan"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20"
                        />
                    </div>

                    <div class="flex items-end gap-2">
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-slate-600 mb-1">Status</label>
                            <select
                                v-model="filters.status"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20"
                            >
                                <option value="">All</option>
                                <option value="open">Open</option>
                                <option value="in_progress">In Progress</option>
                                <option value="resolved">Resolved</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>

                        <button
                            type="button"
                            @click="resetFilters"
                            class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800 disabled:opacity-50 cursor-pointer transition"
                        >
                            Reset
                        </button>
                    </div>
                </div>
            </section>

            <!-- Request Log Modal -->
            <div
                v-if="activeLogItem"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4"
                @click.self="closeHistoryModal"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="history-modal-title"
                    class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 id="history-modal-title" class="text-lg font-bold text-slate-900">
                                Audit History ·
                                <span class="font-mono text-emerald-700">{{ activeLogItem.ticket_code }}</span>
                            </h2>
                            <p class="text-sm text-slate-500">{{ activeLogItem.title }}</p>
                        </div>
                        <button
                            type="button"
                            @click="closeHistoryModal"
                            class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 transition hover:bg-slate-50"
                        >
                            Close
                        </button>
                    </div>

                    <ul class="mt-4 max-h-80 divide-y divide-slate-100 overflow-y-auto">
                        <li
                            v-for="log in activeLogItem.logs ?? []"
                            :key="log.id"
                            class="py-3 first:pt-0 last:pb-0 text-sm"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold capitalize text-slate-900">
                                    {{ (log.action || '').replaceAll('_', ' ') }}
                                </span>
                                <span class="text-xs text-slate-400">
                                    {{ formatTimestamp(log.created_at) }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-slate-600">{{ log.message }}</p>
                            <div
                                v-if="log.from_status || log.to_status"
                                class="mt-1 text-xs text-slate-500"
                            >
                                <span v-if="log.from_status">
                                    {{ formatStatusLabel(log.from_status) }} →
                                </span>
                                <span class="font-medium text-slate-700">
                                    {{ formatStatusLabel(log.to_status) }}
                                </span>
                            </div>
                        </li>
                        <li
                            v-if="!(activeLogItem.logs && activeLogItem.logs.length)"
                            class="py-6 text-center text-sm text-slate-500"
                        >
                            No audit entries recorded yet.
                        </li>
                    </ul>
                </div>
            </div>

            <div v-if="loading" class="text-center py-8 text-sm text-slate-500">
                Loading requests from MariaDB...
            </div>

            <!-- Requests Table -->
            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-100 border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Ticket</th>
                            <th class="px-4 py-3">Title</th>
                            <th class="px-4 py-3">Branch</th>
                            <th class="px-4 py-3">Priority</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr v-for="item in requests" :key="item.id" class="hover:bg-slate-50 transition">
                            <td class="px-4 py-3 font-mono font-semibold text-emerald-700 whitespace-nowrap">
                                {{ item.ticket_code }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ item.title }}</div>
                                <div v-if="item.notes" class="text-xs text-slate-500 mt-0.5">{{ item.notes }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ item.branch }}</td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-block rounded-full border px-2.5 py-0.5 text-xs font-medium capitalize"
                                    :class="priorityBadgeClass(item.priority)"
                                >
                                    {{ item.priority }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <select
                                    :value="item.status"
                                    :disabled="savingId === item.id"
                                    @change="updateRequestStatus(item, $event.target.value)"
                                    class="rounded-full border px-3 py-1 text-xs font-medium cursor-pointer disabled:opacity-60"
                                    :class="statusSelectClass(item.status)"
                                >
                                    <option value="open">Open</option>
                                    <option value="in_progress">In Progress</option>
                                    <option value="resolved">Resolved</option>
                                    <option value="closed">Closed</option>
                                </select>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="openHistoryModal(item)"
                                        class="cursor-pointer rounded-lg border border-slate-300 bg-white px-3 py-1 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
                                    >
                                        History ({{ item.logs?.length ?? 0 }})
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="deletingId === item.id"
                                        @click="openDeleteModal(item)"
                                        class="rounded-lg border border-red-200 bg-red-50 px-3 py-1 text-xs font-medium text-red-700 hover:bg-red-100 disabled:opacity-50 cursor-pointer transition"
                                    >
                                        {{ deletingId === item.id ? 'Deleting...' : 'Delete' }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="requests.length === 0">
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">
                                No matching requests found. Submit one above or reset your filters.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</template>