<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from 'vue';

const requests = ref([]);
const loading = ref(true);
const submitting = ref(false);
const errorMessage = ref('');

const pagination = ref({
    current_page: 1,
    last_page: 1,
    per_page: 10,
    total: 0,
    from: null,
    to: null,
});

const statusCounts = ref({
    total: 0,
    open: 0,
    in_progress: 0,
    resolved: 0,
    closed: 0,
});

const activeLogItem = ref(null);

function openHistoryModal(item) {
    activeLogItem.value = item;
}

function closeHistoryModal() {
    activeLogItem.value = null;
}

const activeCommentItem = ref(null);
const commentForm = ref({
    author: '',
    body: '',
});
const submittingComment = ref(false);
const commentError = ref('');

function openCommentModal(item) {
    commentError.value = '';
    activeCommentItem.value = item;
    commentForm.value = {
        author: item.assigned_to ?? '',
        body: '',
    };
}

function closeCommentModal() {
    if (submittingComment.value) return;
    activeCommentItem.value = null;
    commentError.value = '';
}

const editingItem = ref(null);
const savingEdit = ref(false);
const editError = ref('');
const editForm = ref({
    title: '',
    branch: '',
    priority: 'medium',
    assigned_to: '',
    notes: '',
});

function openEditModal(item) {
    editError.value = '';
    editingItem.value = item;
    editForm.value = {
        title: item.title,
        branch: item.branch,
        priority: item.priority,
        assigned_to: item.assigned_to ?? '',
        notes: item.notes ?? '',
    };
}

function closeEditModal() {
    if (savingEdit.value) return;
    editingItem.value = null;
    editError.value = '';
}

const savingId = ref(null);
const pendingDeleteItem = ref(null);
const deletingId = ref(null);

const filters = ref({
    q: '',
    branch: '',
    status: '',
    assigned_to: '',
});

const form = ref({
    title: '',
    branch: '',
    priority: 'medium',
    assigned_to: '',
    notes: '',
});

let searchTimeout = null;
let skipNextFilterWatch = false;

function syncRowData(updatedData, fallbackItem = null) {
    const targetId = updatedData.id ?? fallbackItem?.id;
    const index = requests.value.findIndex((row) => row.id === targetId);
    const base = index !== -1 ? requests.value[index] : fallbackItem ?? {};

    const merged = {
        ...base,
        ...updatedData,
        logs: Array.isArray(updatedData.logs) ? updatedData.logs : base.logs ?? [],
        comments: Array.isArray(updatedData.comments) ? updatedData.comments : base.comments ?? [],
    };

    if (index !== -1) requests.value[index] = merged;
    if (activeLogItem.value?.id === targetId) activeLogItem.value = merged;
    if (activeCommentItem.value?.id === targetId) activeCommentItem.value = merged;
}

async function fetchRequests(page = pagination.value.current_page) {
    loading.value = true;
    errorMessage.value = '';

    try {
        const params = new URLSearchParams();
        params.set('page', String(page));
        params.set('per_page', String(pagination.value.per_page));
        if (filters.value.q.trim()) params.set('q', filters.value.q.trim());
        if (filters.value.branch.trim()) params.set('branch', filters.value.branch.trim());
        if (filters.value.status) params.set('status', filters.value.status);
        if (filters.value.assigned_to.trim()) params.set('assigned_to', filters.value.assigned_to.trim());

        const res = await fetch(`/api/requests?${params.toString()}`);
        if (!res.ok) throw new Error('Failed to load requests');
        const payload = await res.json();

        requests.value = Array.isArray(payload.data) ? payload.data : [];
        if (payload.meta) pagination.value = payload.meta;
        if (payload.counts) statusCounts.value = payload.counts;

        if (activeLogItem.value) {
            const refreshed = requests.value.find((row) => row.id === activeLogItem.value.id);
            activeLogItem.value = refreshed ?? null;
        }
        if (activeCommentItem.value) {
            const refreshed = requests.value.find((row) => row.id === activeCommentItem.value.id);
            activeCommentItem.value = refreshed ?? null;
        }
    } catch (err) {
        errorMessage.value = err.message;
    } finally {
        loading.value = false;
    }
}

function goToPage(page) {
    if (page < 1 || page > pagination.value.last_page || page === pagination.value.current_page) return;
    fetchRequests(page);
}

function applyStatusCard(statusValue) {
    filters.value.status = filters.value.status === statusValue ? '' : statusValue;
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

        form.value.title = '';
        form.value.branch = '';
        form.value.priority = 'medium';
        form.value.assigned_to = '';
        form.value.notes = '';
        await fetchRequests(1);
    } catch (err) {
        errorMessage.value = 'Network error while saving request.';
    } finally {
        submitting.value = false;
    }
}

async function submitComment() {
    if (!activeCommentItem.value) return;

    const target = activeCommentItem.value;
    submittingComment.value = true;
    commentError.value = '';

    try {
        const res = await fetch(`/api/requests/${target.id}/comments`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify(commentForm.value),
        });

        const data = await res.json();
        if (!res.ok) throw new Error(data.message || 'Failed to add comment.');

        syncRowData(data, target);
        commentForm.value.body = '';
    } catch (err) {
        commentError.value = err.message || 'Network error while saving comment.';
    } finally {
        submittingComment.value = false;
    }
}

async function saveEditRequest() {
    if (!editingItem.value) return;

    const target = editingItem.value;
    savingEdit.value = true;
    editError.value = '';

    try {
        const res = await fetch(`/api/requests/${target.id}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify(editForm.value),
        });

        const data = await res.json();
        if (!res.ok) throw new Error(data.message || 'Failed to update request.');

        syncRowData(data, target);
        editingItem.value = null;
    } catch (err) {
        editError.value = err.message || 'Network error while updating request.';
    } finally {
        savingEdit.value = false;
    }
}

function priorityBadgeClass(priority) {
    if (priority === 'high') return 'bg-red-100 text-red-700 border-red-200';
    if (priority === 'medium') return 'bg-amber-100 text-amber-800 border-amber-200';
    return 'bg-slate-100 text-slate-700 border-slate-200';
}

function statusSelectClass(status) {
    if (status === 'open') return 'bg-blue-100 text-blue-800 border-blue-200';
    if (status === 'in_progress') return 'bg-yellow-100 text-yellow-800 border-yellow-200';
    if (status === 'resolved') return 'bg-green-100 text-green-800 border-green-200';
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

        syncRowData(data, item);
        await fetchRequests(pagination.value.current_page);
    } catch (err) {
        errorMessage.value = err.message || 'Network error while updating status.';
        await fetchRequests(pagination.value.current_page);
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
            headers: { Accept: 'application/json' },
        });

        if (!res.ok) {
            const data = await res.json().catch(() => ({}));
            errorMessage.value = data.message || 'Failed to delete request.';
            return;
        }

        if (activeLogItem.value?.id === item.id) activeLogItem.value = null;
        if (activeCommentItem.value?.id === item.id) activeCommentItem.value = null;
        pendingDeleteItem.value = null;

        const nextPage = requests.value.length === 1 && pagination.value.current_page > 1
            ? pagination.value.current_page - 1
            : pagination.value.current_page;
        await fetchRequests(nextPage);
    } catch (err) {
        errorMessage.value = 'Network error while deleting request.';
    } finally {
        deletingId.value = null;
    }
}

function resetFilters() {
    skipNextFilterWatch = true;
    filters.value.q = '';
    filters.value.branch = '';
    filters.value.status = '';
    filters.value.assigned_to = '';
    fetchRequests(1);
}

function handleKeydown(event) {
    if (event.key !== 'Escape') return;
    if (activeLogItem.value) return closeHistoryModal();
    if (activeCommentItem.value) return closeCommentModal();
    if (editingItem.value) return closeEditModal();
    if (pendingDeleteItem.value && deletingId.value === null) closeDeleteModal();
}

watch(
    filters,
    () => {
        if (skipNextFilterWatch) {
            skipNextFilterWatch = false;
            return;
        }
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            fetchRequests(1);
        }, 250);
    },
    { deep: true }
);

onMounted(() => {
    fetchRequests(1);
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    clearTimeout(searchTimeout);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div class="min-h-screen bg-slate-50 py-10 px-4 text-slate-800">
        <main class="max-w-6xl mx-auto">
            <header class="mb-6">
                <h1 class="text-2xl font-bold text-slate-900">Branch Service Requests</h1>
                <p class="text-sm text-slate-500">Log, assign, comment on, and track store IT and hardware tickets.</p>
            </header>

            <!-- Summary Status Cards -->
            <section class="grid grid-cols-2 sm:grid-cols-5 gap-3 mb-6">
                <button
                    type="button"
                    @click="applyStatusCard('')"
                    class="text-left rounded-xl border p-4 shadow-sm cursor-pointer transition"
                    :class="filters.status === '' ? 'border-emerald-600 bg-emerald-50/60' : 'border-slate-200 bg-white hover:bg-slate-50'"
                >
                    <div class="text-xs font-medium text-slate-500">Total Matching</div>
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ statusCounts.total }}</div>
                </button>
                <button
                    type="button"
                    @click="applyStatusCard('open')"
                    class="text-left rounded-xl border p-4 shadow-sm cursor-pointer transition"
                    :class="filters.status === 'open' ? 'border-blue-600 bg-blue-50/70' : 'border-slate-200 bg-white hover:bg-slate-50'"
                >
                    <div class="text-xs font-medium text-blue-700">Open</div>
                    <div class="mt-1 text-2xl font-bold text-blue-900">{{ statusCounts.open }}</div>
                </button>
                <button
                    type="button"
                    @click="applyStatusCard('in_progress')"
                    class="text-left rounded-xl border p-4 shadow-sm cursor-pointer transition"
                    :class="filters.status === 'in_progress' ? 'border-amber-500 bg-amber-50/70' : 'border-slate-200 bg-white hover:bg-slate-50'"
                >
                    <div class="text-xs font-medium text-amber-700">In Progress</div>
                    <div class="mt-1 text-2xl font-bold text-amber-900">{{ statusCounts.in_progress }}</div>
                </button>
                <button
                    type="button"
                    @click="applyStatusCard('resolved')"
                    class="text-left rounded-xl border p-4 shadow-sm cursor-pointer transition"
                    :class="filters.status === 'resolved' ? 'border-emerald-600 bg-emerald-50/70' : 'border-slate-200 bg-white hover:bg-slate-50'"
                >
                    <div class="text-xs font-medium text-emerald-700">Resolved</div>
                    <div class="mt-1 text-2xl font-bold text-emerald-900">{{ statusCounts.resolved }}</div>
                </button>
                <button
                    type="button"
                    @click="applyStatusCard('closed')"
                    class="text-left rounded-xl border p-4 shadow-sm cursor-pointer transition col-span-2 sm:col-span-1"
                    :class="filters.status === 'closed' ? 'border-red-600 bg-red-50/70' : 'border-slate-200 bg-white hover:bg-slate-50'"
                >
                    <div class="text-xs font-medium text-red-700">Closed</div>
                    <div class="mt-1 text-2xl font-bold text-red-900">{{ statusCounts.closed }}</div>
                </button>
            </section>

            <form
                @submit.prevent="createRequest"
                class="bg-white border border-slate-200 rounded-xl shadow-sm p-6 mb-8 space-y-4"
            >
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700 mb-1">Issue / Request Title</label>
                        <input v-model="form.title" type="text" required placeholder="e.g., Barcode printer offline" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Branch</label>
                        <input v-model="form.branch" type="text" required placeholder="e.g., Caloocan" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Priority</label>
                        <select v-model="form.priority" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Assigned To (optional)</label>
                        <input v-model="form.assigned_to" type="text" placeholder="e.g., Tech 1 / Name" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700 mb-1">Notes (optional)</label>
                        <input v-model="form.notes" type="text" placeholder="Extra context, counter number, or troubleshooting tried..." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="submit" :disabled="submitting" class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800 disabled:opacity-50 cursor-pointer transition">
                        {{ submitting ? 'Saving...' : 'Submit Request' }}
                    </button>
                </div>
            </form>

            <div v-if="errorMessage" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ errorMessage }}
            </div>

            <section class="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-slate-600 mb-1">Search (Ticket, Title, Assignee, Notes)</label>
                        <input v-model="filters.q" type="text" placeholder="e.g., REQ-0001, scanner, USB..." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Branch</label>
                        <input v-model="filters.branch" type="text" placeholder="e.g., Caloocan" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Assignee</label>
                        <input v-model="filters.assigned_to" type="text" placeholder="Name or __unassigned__" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div class="flex items-end gap-2">
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-slate-600 mb-1">Status</label>
                            <select v-model="filters.status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                <option value="">All</option>
                                <option value="open">Open</option>
                                <option value="in_progress">In Progress</option>
                                <option value="resolved">Resolved</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                        <button type="button" @click="resetFilters" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800 cursor-pointer transition">
                            Reset
                        </button>
                    </div>
                </div>
            </section>

            <div v-if="loading" class="text-center py-8 text-sm text-slate-500">
                Loading requests from MariaDB...
            </div>

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-100 border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Ticket</th>
                            <th class="px-4 py-3">Title</th>
                            <th class="px-4 py-3">Branch</th>
                            <th class="px-4 py-3">Assigned To</th>
                            <th class="px-4 py-3">Priority</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr v-for="item in requests" :key="item.id" class="hover:bg-slate-50 transition">
                            <td class="px-4 py-3 font-mono font-semibold text-emerald-700 whitespace-nowrap">{{ item.ticket_code }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ item.title }}</div>
                                <div v-if="item.notes" class="text-xs text-slate-500 mt-0.5">{{ item.notes }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ item.branch }}</td>
                            <td class="px-4 py-3 text-slate-700">
                                <span v-if="item.assigned_to" class="font-medium text-slate-900">{{ item.assigned_to }}</span>
                                <span v-else class="italic text-slate-400">Unassigned</span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-block rounded-full border px-2.5 py-0.5 text-xs font-medium capitalize" :class="priorityBadgeClass(item.priority)">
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
                                    <button type="button" @click="openEditModal(item)" class="rounded-lg border border-slate-300 bg-white px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer transition">
                                        Edit
                                    </button>
                                    <button type="button" @click="openCommentModal(item)" class="rounded-lg border border-slate-300 bg-white px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer transition">
                                        Comments ({{ item.comments?.length ?? 0 }})
                                    </button>
                                    <button type="button" @click="openHistoryModal(item)" class="cursor-pointer rounded-lg border border-slate-300 bg-white px-3 py-1 text-xs font-medium text-slate-700 transition hover:bg-slate-50">
                                        History ({{ item.logs?.length ?? 0 }})
                                    </button>
                                    <button type="button" :disabled="deletingId === item.id" @click="openDeleteModal(item)" class="rounded-lg border border-red-200 bg-red-50 px-3 py-1 text-xs font-medium text-red-700 hover:bg-red-100 disabled:opacity-50 cursor-pointer transition">
                                        {{ deletingId === item.id ? 'Deleting...' : 'Delete' }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="requests.length === 0">
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">
                                No matching requests found. Submit one above or reset your filters.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <div v-if="pagination.total > 0" class="mt-4 flex flex-col sm:flex-row items-center justify-between gap-3 text-sm text-slate-600">
                <div>
                    Showing <span class="font-semibold text-slate-900">{{ pagination.from }}</span>
                    to <span class="font-semibold text-slate-900">{{ pagination.to }}</span>
                    of <span class="font-semibold text-slate-900">{{ pagination.total }}</span> requests
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        :disabled="pagination.current_page <= 1"
                        @click="goToPage(pagination.current_page - 1)"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 cursor-pointer"
                    >
                        Previous
                    </button>
                    <span class="px-2 text-xs font-medium text-slate-700">
                        Page {{ pagination.current_page }} of {{ pagination.last_page }}
                    </span>
                    <button
                        type="button"
                        :disabled="pagination.current_page >= pagination.last_page"
                        @click="goToPage(pagination.current_page + 1)"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 cursor-pointer"
                    >
                        Next
                    </button>
                </div>
            </div>

            <!-- Internal Comments Modal -->
            <div
                v-if="activeCommentItem"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4"
                @click.self="closeCommentModal"
            >
                <div role="dialog" aria-modal="true" class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">
                                Comments · <span class="font-mono text-emerald-700">{{ activeCommentItem.ticket_code }}</span>
                            </h2>
                            <p class="text-sm text-slate-500">{{ activeCommentItem.title }}</p>
                        </div>
                        <button type="button" :disabled="submittingComment" @click="closeCommentModal" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">
                            Close
                        </button>
                    </div>

                    <div v-if="commentError" class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                        {{ commentError }}
                    </div>

                    <form @submit.prevent="submitComment" class="mt-4 space-y-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Author (optional)</label>
                            <input v-model="commentForm.author" type="text" placeholder="e.g., IT Support" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Troubleshooting Note / Comment</label>
                            <textarea v-model="commentForm.body" rows="3" required placeholder="e.g., Checked USB cable and power brick; waiting for replacement." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" :disabled="submittingComment" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50 cursor-pointer">
                                {{ submittingComment ? 'Posting...' : 'Post Comment' }}
                            </button>
                        </div>
                    </form>

                    <ul class="mt-5 max-h-64 divide-y divide-slate-100 overflow-y-auto border-t border-slate-100 pt-3">
                        <li v-for="comment in activeCommentItem.comments ?? []" :key="comment.id" class="py-3 first:pt-0 last:pb-0 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-slate-900">{{ comment.author || 'IT Support' }}</span>
                                <span class="text-xs text-slate-400">{{ formatTimestamp(comment.created_at) }}</span>
                            </div>
                            <p class="mt-1 whitespace-pre-line text-slate-600">{{ comment.body }}</p>
                        </li>
                        <li v-if="!(activeCommentItem.comments && activeCommentItem.comments.length)" class="py-6 text-center text-sm text-slate-500">
                            No comments posted yet.
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Edit Modal -->
            <div
                v-if="editingItem"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4"
                @click.self="closeEditModal"
            >
                <div role="dialog" aria-modal="true" class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">
                                Edit Ticket · <span class="font-mono text-emerald-700">{{ editingItem.ticket_code }}</span>
                            </h2>
                            <p class="text-sm text-slate-500">Update details, assignee, or priority.</p>
                        </div>
                        <button type="button" :disabled="savingEdit" @click="closeEditModal" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50 disabled:opacity-50">
                            Close
                        </button>
                    </div>
                    <div v-if="editError" class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                        {{ editError }}
                    </div>
                    <form @submit.prevent="saveEditRequest" class="mt-4 space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 mb-1">Issue / Request Title</label>
                            <input v-model="editForm.title" type="text" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Branch</label>
                                <input v-model="editForm.branch" type="text" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Priority</label>
                                <select v-model="editForm.priority" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    <option value="low">Low</option>
                                    <option value="medium">Medium</option>
                                    <option value="high">High</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 mb-1">Assigned To</label>
                            <input v-model="editForm.assigned_to" type="text" placeholder="Leave blank to unassign" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 mb-1">Notes</label>
                            <input v-model="editForm.notes" type="text" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" :disabled="savingEdit" @click="closeEditModal" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit" :disabled="savingEdit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800 cursor-pointer">
                                {{ savingEdit ? 'Saving...' : 'Save Changes' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Audit History Modal -->
            <div
                v-if="activeLogItem"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4"
                @click.self="closeHistoryModal"
            >
                <div role="dialog" aria-modal="true" class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">
                                Audit History · <span class="font-mono text-emerald-700">{{ activeLogItem.ticket_code }}</span>
                            </h2>
                            <p class="text-sm text-slate-500">{{ activeLogItem.title }}</p>
                        </div>
                        <button type="button" @click="closeHistoryModal" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">
                            Close
                        </button>
                    </div>
                    <ul class="mt-4 max-h-80 divide-y divide-slate-100 overflow-y-auto">
                        <li v-for="log in activeLogItem.logs ?? []" :key="log.id" class="py-3 first:pt-0 last:pb-0 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold capitalize text-slate-900">{{ (log.action || '').replaceAll('_', ' ') }}</span>
                                <span class="text-xs text-slate-400">{{ formatTimestamp(log.created_at) }}</span>
                            </div>
                            <p class="mt-0.5 text-slate-600">{{ log.message }}</p>
                            <div v-if="log.from_status || log.to_status" class="mt-1 text-xs text-slate-500">
                                <span v-if="log.from_status">{{ formatStatusLabel(log.from_status) }} → </span>
                                <span class="font-medium text-slate-700">{{ formatStatusLabel(log.to_status) }}</span>
                            </div>
                        </li>
                        <li v-if="!(activeLogItem.logs && activeLogItem.logs.length)" class="py-6 text-center text-sm text-slate-500">
                            No audit entries recorded yet.
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Delete Confirmation Modal -->
            <div
                v-if="pendingDeleteItem"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4"
                @click.self="closeDeleteModal"
            >
                <div role="dialog" aria-modal="true" class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-xl">
                    <h2 class="text-lg font-bold text-slate-900">Delete Service Request</h2>
                    <p class="mt-2 text-sm text-slate-600">
                        Permanently remove <span class="font-mono font-semibold text-slate-900">{{ pendingDeleteItem.ticket_code }}</span>?
                    </p>
                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" :disabled="deletingId !== null" @click="closeDeleteModal" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Cancel
                        </button>
                        <button type="button" :disabled="deletingId !== null" @click="confirmDelete" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 cursor-pointer">
                            {{ deletingId !== null ? 'Deleting...' : 'Delete Ticket' }}
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>