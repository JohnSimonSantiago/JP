<template>
    <Layout>
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between gap-3 mb-6">
                <div>
                    <h1 class="text-2xl font-bold text-gray-800">Approvals</h1>
                    <p class="text-sm text-gray-500">
                        New signups waiting. Check their ID before approving.
                    </p>
                </div>
                <button
                    @click="fetchList"
                    :disabled="loading"
                    class="px-4 py-3 rounded-xl border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 disabled:opacity-50"
                >
                    <i class="pi pi-refresh mr-1" :class="{ 'pi-spin': loading }"></i> Refresh
                </button>
            </div>

            <!-- Result of the last approval -->
            <div
                v-if="notice"
                class="flex items-start justify-between gap-3 rounded-xl border p-4 mb-4"
                :class="notice.ok ? 'bg-green-50 border-green-200 text-green-800' : 'bg-red-50 border-red-200 text-red-800'"
                role="alert"
            >
                <span>{{ notice.text }}</span>
                <button @click="notice = null" class="px-2" aria-label="Close message">
                    <i class="pi pi-times"></i>
                </button>
            </div>

            <p v-if="error" class="text-center py-8 text-red-500">
                {{ error }}
                <button @click="fetchList" class="underline font-medium ml-1">Try again</button>
            </p>
            <div v-else-if="loading && users.length === 0" class="text-center py-10 text-gray-400">
                <i class="pi pi-spin pi-spinner text-2xl"></i>
            </div>
            <p v-else-if="users.length === 0" class="text-center py-10 text-gray-400">
                No one is waiting.
            </p>

            <div v-else class="space-y-3">
                <div
                    v-for="u in users"
                    :key="u.id"
                    class="bg-white rounded-xl shadow-sm border border-gray-100 p-4"
                >
                    <div class="flex items-start gap-3">
                        <img
                            v-if="u.profile_image"
                            :src="`/storage/profiles/${u.profile_image}`"
                            :alt="u.name"
                            class="w-12 h-12 rounded-full object-cover flex-shrink-0"
                        />
                        <div
                            v-else
                            class="w-12 h-12 rounded-full bg-gray-200 flex items-center justify-center flex-shrink-0"
                        >
                            <i class="pi pi-user text-gray-500"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-lg font-semibold text-gray-800 break-words">{{ u.name }}</p>
                            <p v-if="u.full_name" class="text-sm text-gray-600 break-words">{{ u.full_name }}</p>
                            <p v-if="u.email" class="text-sm text-gray-500 break-words">{{ u.email }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">Signed up {{ dateTime(u.created_at) }}</p>
                        </div>
                        <span
                            v-if="u.fee_to_collect"
                            class="px-3 py-1 rounded-full text-sm font-semibold bg-indigo-100 text-indigo-700 flex-shrink-0"
                        >
                            Collect {{ u.fee_text }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-4">
                        <button
                            v-if="u.has_valid_id"
                            @click="openId(u)"
                            class="py-3 rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 font-medium"
                        >
                            <i class="pi pi-id-card mr-1"></i> View ID
                        </button>
                        <p v-else class="py-3 text-center text-sm text-gray-400">No ID uploaded</p>
                        <button
                            @click="approve(u)"
                            :disabled="approvingId !== null"
                            class="py-3 rounded-xl bg-green-600 hover:bg-green-700 text-white font-semibold disabled:opacity-50"
                        >
                            <i v-if="approvingId === u.id" class="pi pi-spin pi-spinner mr-1"></i>
                            {{ u.fee_to_collect ? "Paid, approve" : "Approve" }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ID photo (private: loaded with the login token, released on close) -->
        <div
            v-if="idUser"
            class="fixed inset-0 z-50 bg-black bg-opacity-50 flex items-center justify-center p-4"
            @click.self="closeId"
        >
            <div class="bg-white rounded-2xl w-full max-w-lg p-6">
                <h3 class="text-lg font-bold text-gray-800">{{ idUser.name }}</h3>
                <p class="text-sm text-gray-500 mb-3">{{ idUser.full_name || "No full name" }}</p>
                <div class="min-h-[10rem] flex items-center justify-center bg-gray-50 rounded-lg">
                    <i v-if="idImage.loading" class="pi pi-spin pi-spinner text-2xl text-gray-400"></i>
                    <p v-else-if="idImage.error" class="text-sm text-red-500 px-4 text-center">{{ idImage.error }}</p>
                    <img v-else :src="idImage.url" alt="Uploaded ID or selfie" class="w-full rounded-lg object-contain max-h-[60vh]" />
                </div>
                <button @click="closeId" class="mt-4 w-full py-4 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 font-medium">
                    Close
                </button>
            </div>
        </div>
    </Layout>
</template>

<script>
// Staff counter: approve new signups. No revoke, delete, roles, passwords or waiving:
// the server allows none of those here. Fee signups are approved as "paid".
import axios from "axios";

export default {
    name: "StaffApprovals",
    data() {
        return {
            users: [],
            loading: false,
            error: null,
            notice: null, // { ok, text }
            approvingId: null,
            idUser: null,
            idImage: { url: null, loading: false, error: null },
        };
    },
    mounted() {
        this.fetchList();
    },
    beforeUnmount() {
        this.closeId();
    },
    methods: {
        headers() {
            return { Authorization: `Bearer ${localStorage.getItem("auth-token")}` };
        },
        async fetchList() {
            const requestNo = (this._req = (this._req || 0) + 1);
            this.loading = true;
            this.error = null;
            try {
                const res = await axios.get("/api/lounge/approvals", { headers: this.headers() });
                if (requestNo !== this._req) return;
                this.users = res.data.users;
            } catch (e) {
                if (requestNo !== this._req) return;
                this.error = e.response?.data?.message || "Couldn't load the list.";
            } finally {
                if (requestNo === this._req) this.loading = false;
            }
        },
        async approve(u) {
            if (this.approvingId !== null) return;
            const question = u.fee_to_collect
                ? `Did you collect ${u.fee_text} from ${u.name}? Approve them now?`
                : `Approve ${u.name}?`;
            if (!confirm(question)) return;

            this.approvingId = u.id;
            this.notice = null;
            try {
                const res = await axios.post(`/api/lounge/approvals/${u.id}/approve`, {}, { headers: this.headers() });
                this.notice = { ok: true, text: res.data.message || `${u.name} approved.` };
                this.users = this.users.filter((x) => x.id !== u.id);
                this.$toast?.add({ severity: "success", summary: "Approved", detail: this.notice.text, life: 4000 });
            } catch (e) {
                this.notice = !e.response
                    ? { ok: false, text: `No connection. Check whether ${u.name} was approved before trying again.` }
                    : { ok: false, text: e.response.data?.message || "Couldn't approve. Please try again." };
                this.$toast?.add({ severity: "error", summary: "Not approved", detail: this.notice.text, life: 5000 });
                this.fetchList(); // e.g. someone else just approved them
            } finally {
                this.approvingId = null;
                window.dispatchEvent(new Event("approvals-changed")); // menu badge
                window.scrollTo({ top: 0, behavior: "smooth" });
            }
        },
        async openId(u) {
            this.closeId();
            this.idUser = u;
            this.idImage = { url: null, loading: true, error: null };
            try {
                const res = await axios.get(`/api/lounge/approvals/${u.id}/valid-id`, {
                    responseType: "blob",
                    headers: this.headers(),
                });
                const url = URL.createObjectURL(res.data);
                if (this.idUser !== u) return URL.revokeObjectURL(url); // closed meanwhile
                this.idImage.url = url;
            } catch (e) {
                if (this.idUser === u) {
                    this.idImage.error =
                        e.response?.status === 404
                            ? "No ID file was found."
                            : e.response?.status === 403
                              ? "This person was already approved."
                              : "Couldn't load the ID. Try again.";
                }
            } finally {
                if (this.idUser === u) this.idImage.loading = false;
            }
        },
        closeId() {
            if (this.idImage.url) URL.revokeObjectURL(this.idImage.url);
            this.idImage = { url: null, loading: false, error: null };
            this.idUser = null;
        },
        dateTime(v) {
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
