<script setup>
import { ref, onMounted } from 'vue';

const requests = ref([]);
const loading = ref(true);
const submitting = ref(false);
const errorMessage = ref('');

const form = ref({
    title: '',
    branch: '',
    priority: 'medium',
    notes: '',
});

async function fetchRequests() {
    loading.value = true;
    errorMessage.value = '';

    try {
        const res = await fetch('/api/requests');
        if (!res.ok) throw new Error('Failed to load requests');
        requests.value = await res.json();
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
                'Accept': 'application/json',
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

// Helper function to map priority values to Tailwind badge colors
function priorityBadgeClass(priority) {
    if (priority === 'high') return 'bg-red-100 text-red-700 border-red-200';
    if (priority === 'medium') return 'bg-amber-100 text-amber-800 border-amber-200';
    return 'bg-slate-100 text-slate-700 border-slate-200';
}

onMounted(() => {
    fetchRequests();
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

            <!-- Feedback Messages -->
            <div v-if="errorMessage" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                {{ errorMessage }}
            </div>

            <div v-if="loading" class="text-center py-8 text-sm text-slate-500">
                Loading requests from MariaDB...
            </div>

            <!-- Requests Table -->
            <div v-else class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-100 border-b border-slate-200 text-xs uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Ticket</th>
                            <th class="px-4 py-3">Title</th>
                            <th class="px-4 py-3">Branch</th>
                            <th class="px-4 py-3">Priority</th>
                            <th class="px-4 py-3">Status</th>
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
                                <span class="inline-block rounded-full bg-blue-50 border border-blue-200 px-2.5 py-0.5 text-xs font-medium text-blue-700 capitalize">
                                    {{ item.status.replace('_', ' ') }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="requests.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-slate-500">
                                No requests yet. Submit one above to test MariaDB!
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</template>