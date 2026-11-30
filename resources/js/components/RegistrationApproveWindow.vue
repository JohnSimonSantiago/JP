<template>
    <div>
        <!-- Approve -->
        <div v-if="approving" class="fixed inset-0 z-50 bg-black bg-opacity-50 flex items-center justify-center p-4" @click.self="closeModals">
            <div class="bg-white rounded-2xl w-full max-w-md max-h-[92vh] overflow-y-auto p-6">
                <h3 class="text-lg font-bold text-gray-800">Approve {{ approving.username }}</h3>
                <p class="text-sm text-gray-500 mb-4">Check their ID and collect the payment first.</p>

                <div class="rounded-xl p-4 mb-3" :class="form.waive ? 'bg-amber-50 text-amber-800' : 'bg-green-50 text-green-800'">
                    <template v-if="form.waive">
                        <p class="text-xl font-bold">No payment</p>
                        <p class="text-sm">No bonus. They can log in.</p>
                    </template>
                    <template v-else>
                        <p class="text-xl font-bold">Collect ₱{{ feeMoney(approving.fee_amount) }}</p>
                        <p class="text-sm">They get {{ bonusText(approving) }} and can log in.</p>
                    </template>
                </div>

                <button
                    type="button"
                    @click="form.waive = !form.waive"
                    :aria-pressed="form.waive"
                    class="w-full py-3 mb-4 rounded-xl border-2 font-semibold"
                    :class="form.waive ? 'border-amber-500 bg-amber-50 text-amber-700' : 'border-gray-200 text-gray-600'"
                >
                    <i class="pi mr-1" :class="form.waive ? 'pi-check-square' : 'pi-stop'"></i> Waive fee
                </button>

                <label class="block text-sm font-medium text-gray-700 mb-4">
                    Note {{ form.waive ? "(required: why is it waived?)" : "(optional)" }}
                    <textarea v-model="form.notes" rows="2" maxlength="500" :class="inputClass"></textarea>
                </label>

                <p v-if="modalError" class="text-sm text-red-600 mb-3">{{ modalError }}</p>
                <div class="grid grid-cols-2 gap-2">
                    <button @click="closeModals" :disabled="sending" class="py-4 rounded-xl border border-gray-200 text-gray-700 font-medium disabled:opacity-50">
                        Cancel
                    </button>
                    <button
                        @click="confirmApprove"
                        :disabled="sending || !canApprove"
                        class="py-4 rounded-xl bg-green-600 hover:bg-green-700 text-white font-semibold disabled:opacity-50"
                    >
                        {{ sending ? "Saving..." : form.waive ? "Approve, no payment" : "Paid, approve" }}
                    </button>
                </div>
            </div>
        </div>

    </div>
</template>

<script>
// Payment window for approving a fee signup. The parent calls openApprove(registration)
// through a ref, and gets "done" { ok, text } afterwards.
import axios from "axios";
import { feeMoney, bonusText } from "@/utils/registrations";

export default {
    name: "RegistrationApproveWindow",
    emits: ["done"],
    data() {
        return {
            inputClass:
                "mt-1 w-full border border-gray-300 rounded-xl px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-indigo-300",
            approving: null,
            form: { waive: false, notes: "" },
            sending: false,
            modalError: null,
        };
    },
    computed: {
        canApprove() {
            return !this.form.waive || this.form.notes.trim() !== "";
        },
    },
    methods: {
        feeMoney,
        bonusText,
        headers() {
            return { Authorization: `Bearer ${localStorage.getItem("auth-token")}` };
        },
        errorText(e, fallback) {
            const errors = e.response?.data?.errors;
            if (errors) return Object.values(errors)[0][0];
            return e.response?.data?.message || fallback;
        },

        openApprove(r) {
            this.modalError = null;
            this.form = { waive: false, notes: "" };
            this.approving = r;
        },
        closeModals() {
            if (this.sending) return;
            this.approving = null;
        },
        confirmApprove() {
            if (!this.canApprove) return;
            this.send(`/api/admin/registrations/${this.approving.id}/approve`, {
                waive_fee: this.form.waive,
                notes: this.form.notes.trim() || null,
            });
        },
        async send(url, body) {
            if (this.sending) return;
            this.sending = true;
            this.modalError = null;
            let done = true;
            let notice = null;
            try {
                const res = await axios.post(url, body, { headers: this.headers() });
                notice = { ok: true, text: res.data.message };
            } catch (e) {
                if (!e.response) {
                    // It may have been saved: show the real status instead of guessing
                    notice = { ok: false, text: "No connection. Check this person's status before trying again." };
                } else if ([404, 409].includes(e.response.status)) {
                    notice = { ok: false, text: this.errorText(e, "This registration changed.") };
                } else {
                    this.modalError = this.errorText(e, "Couldn't save. Please try again.");
                    done = false;
                }
            } finally {
                this.sending = false;
            }
            if (!done) return;
            this.closeModals();
            this.$emit("done", notice);
        },
    },
};
</script>
