<template>
    <!-- Top of User Management: fee switch and amounts, then payment totals and records -->
    <div class="space-y-4 mb-8">
        <!-- Settings -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="font-semibold text-gray-800">Registration fee</h2>
                    <p v-if="saved" class="text-sm text-gray-500">
                        <template v-if="saved.fee_enabled">
                            ₱{{ feeMoney(saved.fee_amount) }} · bonus {{ bonusText(saved) }}
                        </template>
                        <template v-else>Registration is free, no bonus</template>
                    </p>
                </div>
                <span
                    v-if="saved"
                    class="px-3 py-1 rounded-full text-sm font-semibold flex-shrink-0"
                    :class="saved.fee_enabled ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'"
                >
                    {{ saved.fee_enabled ? "ON" : "OFF" }}
                </span>
            </div>

            <div v-if="settingsError" class="text-sm text-red-500">
                {{ settingsError }}
                <button @click="fetchSettings" class="underline font-medium ml-1">Try again</button>
            </div>
            <div v-else-if="!form" class="text-center py-6 text-gray-400">
                <i class="pi pi-spin pi-spinner text-xl"></i>
            </div>
            <form v-else class="space-y-4" @submit.prevent="saveSettings">
                <div class="grid grid-cols-2 gap-2 bg-gray-100 p-1 rounded-xl">
                    <button
                        v-for="o in [{ v: false, t: 'OFF (free)' }, { v: true, t: 'ON (fee required)' }]"
                        :key="o.t"
                        type="button"
                        @click="form.fee_enabled = o.v"
                        class="py-3 rounded-lg font-semibold transition-colors"
                        :class="form.fee_enabled === o.v
                            ? (o.v ? 'bg-green-600 text-white shadow' : 'bg-white text-gray-800 shadow')
                            : 'text-gray-500'"
                    >
                        {{ o.t }}
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <label class="block text-sm font-medium text-gray-700">
                        Fee (₱)
                        <input v-model="form.fee_amount" type="number" min="0" step="0.01" required :class="inputClass" />
                    </label>
                    <label class="block text-sm font-medium text-gray-700">
                        Bonus Coins
                        <input v-model="form.bonus_coins" type="number" min="0" step="1" required :class="inputClass" />
                    </label>
                    <label class="block text-sm font-medium text-gray-700">
                        Bonus hours
                        <input v-model="form.bonus_hours" type="number" min="0" step="0.5" required :class="inputClass" />
                    </label>
                </div>
                <p class="text-xs text-gray-400">
                    Only new signups use these. People who already signed up keep the fee and bonus from that time.
                </p>
                <p v-if="settingsMsg" class="text-sm" :class="settingsMsg.ok ? 'text-green-600' : 'text-red-600'">
                    {{ settingsMsg.text }}
                </p>
                <button
                    type="submit"
                    :disabled="savingSettings"
                    class="w-full sm:w-auto px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold disabled:opacity-50"
                >
                    {{ savingSettings ? "Saving..." : "Save" }}
                </button>
            </form>
        </div>

        <!-- Payment records: totals always show; the details fold -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <h2 class="font-semibold text-gray-800">Payment records</h2>
                <DateRangePicker @change="onRange" />
            </div>

            <p v-if="totalsError" class="text-sm text-red-500 mb-3">{{ totalsError }}</p>
            <div v-else class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                <div class="bg-green-50 rounded-lg p-3">
                    <p class="text-xs text-green-600">Collected</p>
                    <p class="text-lg font-bold text-green-700">{{ totals ? "₱" + feeMoney(totals.revenue) : "—" }}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-3">
                    <p class="text-xs text-gray-400">Approved</p>
                    <p class="text-lg font-bold text-gray-800">
                        {{ totals ? totals.approved : "—" }}
                        <span v-if="totals && totals.waived > 0" class="text-xs font-normal text-gray-400">
                            ({{ totals.waived }} waived)
                        </span>
                    </p>
                </div>
                <div class="bg-gray-50 rounded-lg p-3">
                    <p class="text-xs text-gray-400">Bonus Coins given</p>
                    <p class="text-lg font-bold text-gray-800">
                        <CoinAmount v-if="totals" :value="totals.bonus_coins" />
                        <template v-else>—</template>
                    </p>
                </div>
                <div class="bg-gray-50 rounded-lg p-3">
                    <p class="text-xs text-gray-400">Bonus time given</p>
                    <p class="text-lg font-bold text-gray-800">{{ totals ? bonusHours(totals.bonus_minutes) : "—" }}</p>
                </div>
            </div>

            <button
                @click="toggleDetails"
                :aria-expanded="showDetails"
                class="w-full flex items-center justify-between py-3 px-4 rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 font-medium"
            >
                {{ showDetails ? "Hide details" : "Show details" }}
                <i class="pi text-gray-400" :class="showDetails ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
            </button>

            <div v-if="showDetails" class="mt-4">
                <div class="relative mb-4">
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Search by username or full name..."
                        class="w-full border border-gray-200 rounded-xl px-4 py-3 pr-10 focus:outline-none focus:ring-2 focus:ring-indigo-300"
                        @input="onSearch"
                    />
                    <i class="pi pi-search absolute right-4 top-4 text-gray-400"></i>
                </div>

                <p v-if="listError" class="text-center py-6 text-red-500">{{ listError }}</p>
                <div v-else-if="loading && rows.length === 0" class="text-center py-8 text-gray-400">
                    <i class="pi pi-spin pi-spinner text-2xl"></i>
                </div>
                <p v-else-if="rows.length === 0" class="text-center py-6 text-gray-400">
                    {{ search.trim() ? "No one here matches your search." : "No payments for these dates." }}
                </p>

                <div v-else class="space-y-3" :class="{ 'opacity-60': loading }">
                    <div
                        v-for="r in rows"
                        :key="r.id"
                        class="bg-white rounded-xl shadow-sm border border-gray-100 p-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-lg font-semibold text-gray-800 break-words">{{ r.username }}</p>
                                <p v-if="r.full_name" class="text-sm text-gray-600 break-words">{{ r.full_name }}</p>
                                <p class="text-xs text-gray-400 mt-0.5">Signed up {{ dateTime(r.created_at) }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 mt-3 text-center">
                            <div class="bg-gray-50 rounded-lg p-2">
                                <p class="text-xs text-gray-400">Fee</p>
                                <p class="font-bold text-gray-800" :class="{ 'line-through text-gray-400': r.fee_waived }">
                                    ₱{{ feeMoney(r.fee_amount) }}
                                </p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-2">
                                <p class="text-xs text-gray-400">Coins</p>
                                <p class="font-bold text-gray-800" :class="{ 'line-through text-gray-400': r.fee_waived }">
                                    <CoinAmount :value="r.bonus_coins" :label="false" />
                                </p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-2">
                                <p class="text-xs text-gray-400">Time</p>
                                <p class="font-bold text-gray-800" :class="{ 'line-through text-gray-400': r.fee_waived }">
                                    {{ bonusHours(r.bonus_minutes) }}
                                </p>
                            </div>
                        </div>

                        <div class="text-sm text-gray-500 mt-3 space-y-0.5">
                            <p>
                                <span v-if="r.fee_waived" class="font-medium text-amber-700">Fee waived, no bonus</span>
                                <span v-else class="font-medium text-gray-700">Fee paid</span>
                                · approved by {{ r.approved_by?.name || "a deleted account" }}, {{ dateTime(r.approved_at) }}
                            </p>
                            <p v-if="r.notes" class="break-words">Note: {{ r.notes }}</p>
                            <p v-if="!r.user_id" class="text-red-500">Account deleted</p>
                        </div>
                    </div>

                    <button
                        v-if="page < lastPage"
                        @click="fetchList(false)"
                        :disabled="loading"
                        class="w-full py-3 rounded-xl border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 font-medium disabled:opacity-50"
                    >
                        Load more
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import axios from "axios";
import CoinAmount from "@/components/CoinAmount.vue";
import DateRangePicker from "@/components/DateRangePicker.vue";
import { feeMoney, bonusHours, bonusText } from "@/utils/registrations";

export default {
    name: "RegistrationFeeBox",
    components: { CoinAmount, DateRangePicker },
    data() {
        return {
            inputClass:
                "mt-1 w-full border border-gray-300 rounded-xl px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-indigo-300",

            // Settings: saved = what the server has, form = what's being typed
            saved: null,
            form: null,
            savingSettings: false,
            settingsMsg: null,
            settingsError: null,

            // Totals for the chosen dates (always shown)
            totals: null,
            totalsError: null,

            // Details (loaded only while open)
            showDetails: false,
            rows: [],
            search: "",
            from: null,
            to: null,
            page: 1,
            lastPage: 1,
            loading: false,
            listError: null,
        };
    },
    mounted() {
        this.fetchSettings(); // totals load when the DateRangePicker fires "today"
        window.addEventListener("approvals-changed", this.refresh);
    },
    beforeUnmount() {
        clearTimeout(this._searchTimer);
        window.removeEventListener("approvals-changed", this.refresh);
    },
    methods: {
        headers() {
            return { Authorization: `Bearer ${localStorage.getItem("auth-token")}` };
        },
        errorText(e, fallback) {
            const errors = e.response?.data?.errors;
            if (errors) return Object.values(errors)[0][0];
            return e.response?.data?.message || fallback;
        },

        // ── Settings ──
        setSettings(s) {
            this.saved = s;
            this.form = {
                fee_enabled: s.fee_enabled,
                fee_amount: s.fee_amount,
                bonus_coins: s.bonus_coins,
                bonus_hours: s.bonus_hours,
            };
        },
        async fetchSettings() {
            this.settingsError = null;
            try {
                const res = await axios.get("/api/admin/registrations/settings", { headers: this.headers() });
                this.setSettings(res.data.settings);
            } catch (e) {
                this.settingsError = this.errorText(e, "Couldn't load the settings.");
            }
        },
        async saveSettings() {
            if (this.savingSettings) return;
            this.savingSettings = true;
            this.settingsMsg = null;
            try {
                const res = await axios.put("/api/admin/registrations/settings", this.form, { headers: this.headers() });
                this.setSettings(res.data.settings);
                this.settingsMsg = { ok: true, text: res.data.message };
            } catch (e) {
                this.settingsMsg = { ok: false, text: this.errorText(e, "Couldn't save. Please try again.") };
            } finally {
                this.savingSettings = false;
            }
        },

        // ── Payment records ──
        onRange({ from, to }) {
            this.from = from;
            this.to = to;
            this.totals = null;
            this.rows = [];
            this.refresh();
        },
        refresh() {
            this.fetchTotals();
            if (this.showDetails) this.fetchList(true);
        },
        toggleDetails() {
            this.showDetails = !this.showDetails;
            if (this.showDetails) this.fetchList(true);
        },
        async fetchTotals() {
            const requestNo = (this._totalsNo = (this._totalsNo || 0) + 1);
            this.totalsError = null;
            try {
                const res = await axios.get("/api/admin/reports/registrations", {
                    headers: this.headers(),
                    params: { from: this.from, to: this.to },
                });
                if (requestNo !== this._totalsNo) return; // a newer request won
                this.totals = res.data;
            } catch (e) {
                if (requestNo !== this._totalsNo) return;
                this.totalsError = this.errorText(e, "Couldn't load the totals.");
            }
        },
        onSearch() {
            clearTimeout(this._searchTimer);
            this._searchTimer = setTimeout(() => this.fetchList(true), 300);
        },
        // reset = start again at page 1; otherwise add the next page
        async fetchList(reset) {
            const requestNo = (this._requestNo = (this._requestNo || 0) + 1);
            this.loading = true;
            this.listError = null;
            try {
                const res = await axios.get("/api/admin/registrations", {
                    headers: this.headers(),
                    params: {
                        search: this.search.trim() || null,
                        from: this.from,
                        to: this.to,
                        page: reset ? 1 : this.page + 1,
                    },
                });
                if (requestNo !== this._requestNo) return; // a newer request won
                const incoming = res.data.registrations;
                const known = new Set(reset ? [] : this.rows.map((r) => r.id));
                this.rows = (reset ? [] : this.rows).concat(incoming.filter((r) => !known.has(r.id)));
                this.page = res.data.pagination.current_page;
                this.lastPage = res.data.pagination.last_page;
            } catch (e) {
                if (requestNo !== this._requestNo) return;
                this.rows = [];
                this.listError = this.errorText(e, "Couldn't load the registrations.");
            } finally {
                if (requestNo === this._requestNo) this.loading = false;
            }
        },

        // ── Display ──
        feeMoney,
        bonusHours,
        bonusText,
        dateTime(v) {
            if (!v) return "—";
            return new Date(v).toLocaleString("en-PH", {
                timeZone: "Asia/Manila",
                month: "short",
                day: "numeric",
                year: "numeric",
                hour: "numeric",
                minute: "2-digit",
            });
        },
    },
};
</script>
