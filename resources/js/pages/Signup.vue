<template>
    <section class="flex min-h-[100dvh] bg-gray-50 dark:bg-gray-900">
        <div
            class="flex flex-col items-center justify-center w-full sm:max-w-lg px-4 py-2 sm:px-6 sm:py-8 mx-auto"
        >
            <!-- Enhanced Logo Section -->
            <div class="flex flex-col items-center mb-3 sm:mb-8">
                <div
                    class="flex items-center justify-center w-24 h-24 mb-1 sm:w-32 sm:h-32 sm:mb-4 bg-blue-100 dark:bg-blue-900 rounded-full"
                >
                    <img
                        src="../../../public/MainIcon.png"
                        alt="JP Logo"
                        class="w-20 h-20 sm:w-24 sm:h-24 rounded-full"
                    />
                </div>
                <h1
                    class="text-xl sm:text-3xl whitespace-nowrap font-bold text-gray-900 dark:text-white text-center"
                >
                    Welcome to Level Lounge
                </h1>
                <p
                    class="hidden sm:block text-sm text-gray-600 dark:text-gray-400 mt-2 text-center"
                >
                    Create your account to get started
                </p>
            </div>

            <div
                class="w-full bg-white rounded-lg shadow dark:border md:mt-0 sm:max-w-md xl:p-0 dark:bg-gray-800 dark:border-gray-700"
            >
                <div class="p-4 space-y-3 sm:p-8 sm:space-y-6">
                    <h2
                        class="text-lg sm:text-xl font-bold leading-tight tracking-tight text-gray-900 md:text-2xl dark:text-white text-center"
                    >
                        Create an account
                    </h2>

                    <!-- Admin Approval Notice -->
                    <div
                        class="bg-blue-50 border border-blue-200 rounded-lg p-2 sm:p-4 dark:bg-blue-900/20 dark:border-blue-800"
                    >
                        <div class="flex items-start">
                            <div class="flex-shrink-0">
                                <svg
                                    class="w-5 h-5 text-blue-600 dark:text-blue-400 mt-0.5"
                                    fill="currentColor"
                                    viewBox="0 0 20 20"
                                >
                                    <path
                                        fill-rule="evenodd"
                                        d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z"
                                        clip-rule="evenodd"
                                    />
                                </svg>
                            </div>
                            <div class="ml-2 sm:ml-3">
                                <p
                                    class="text-xs sm:text-sm text-blue-700 dark:text-blue-300"
                                >
                                    <strong>Please note:</strong>
                                    <template v-if="feeRequired">
                                        You can log in once your payment and ID
                                        are approved.
                                    </template>
                                    <template v-else>
                                        After creating your account, please wait
                                        for admin approval before you can access
                                        the system.
                                    </template>
                                </p>
                            </div>
                        </div>
                    </div>

                    <form
                        class="space-y-3 sm:space-y-6"
                        @submit.prevent="signup"
                    >
                        <div>
                            <label
                                for="name"
                                class="block mb-1 sm:mb-2 text-sm font-medium text-gray-900 dark:text-white"
                            >
                                Your username
                            </label>
                            <input
                                v-model="name"
                                type="text"
                                name="name"
                                id="name"
                                placeholder="e.g. juan123"
                                autocomplete="username"
                                autocapitalize="none"
                                required
                                class="bg-gray-50 border border-gray-300 text-gray-900 sm:text-sm rounded-lg focus:ring-primary-600 focus:border-primary-600 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500"
                            />
                            <p
                                class="mt-1 text-xs text-gray-500 dark:text-gray-400"
                            >
                                At least 4 characters. Letters and numbers only.
                                No spaces or symbols. Don't use your email (e.g.
                                username@gmail.com).
                            </p>
                            <p
                                v-if="usernameError"
                                class="mt-1 text-sm text-red-600 dark:text-red-400"
                            >
                                {{ usernameError }}
                            </p>
                        </div>
                        <div>
                            <label
                                for="full_name"
                                class="block mb-1 sm:mb-2 text-sm font-medium text-gray-900 dark:text-white"
                            >
                                Full Name
                            </label>
                            <input
                                v-model="full_name"
                                type="text"
                                name="full_name"
                                id="full_name"
                                placeholder="Your full legal name"
                                required
                                class="bg-gray-50 border border-gray-300 text-gray-900 sm:text-sm rounded-lg focus:ring-primary-600 focus:border-primary-600 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500"
                            />
                        </div>
                        <div>
                            <label
                                for="password"
                                class="block mb-1 sm:mb-2 text-sm font-medium text-gray-900 dark:text-white"
                            >
                                Password
                            </label>
                            <div class="relative">
                                <input
                                    v-model="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    name="password"
                                    id="password"
                                    placeholder="••••••••"
                                    required
                                    class="bg-gray-50 border border-gray-300 text-gray-900 sm:text-sm rounded-lg focus:ring-primary-600 focus:border-primary-600 block w-full p-2.5 pr-10 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500"
                                />
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600 dark:text-gray-300 dark:hover:text-gray-100"
                                >
                                    <svg
                                        v-if="!showPassword"
                                        class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"
                                        />
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"
                                        />
                                    </svg>
                                    <svg
                                        v-else
                                        class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L8.464 8.464m1.414 1.414L12 12m-3.122-3.122l1.415-1.414M12 12l2.122 2.122m0 0l1.414 1.414M12 12l-2.122-2.122"
                                        />
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M3 3l18 18"
                                        />
                                    </svg>
                                </button>
                            </div>
                            <p
                                v-if="
                                    password.length > 0 && password.length < 8
                                "
                                class="mt-1 text-sm text-red-600 dark:text-red-400"
                            >
                                Password must be at least 8 characters ({{
                                    password.length
                                }}/8)
                            </p>
                            <p
                                v-else-if="password.length >= 8"
                                class="mt-1 text-sm text-green-600 dark:text-green-400"
                            >
                                Password length is valid ✓
                            </p>
                        </div>
                        <div>
                            <label
                                for="confirm_password"
                                class="block mb-1 sm:mb-2 text-sm font-medium text-gray-900 dark:text-white"
                            >
                                Confirm Password
                            </label>
                            <div class="relative">
                                <input
                                    v-model="confirmPassword"
                                    :type="
                                        showConfirmPassword
                                            ? 'text'
                                            : 'password'
                                    "
                                    name="confirm_password"
                                    id="confirm_password"
                                    placeholder="••••••••"
                                    required
                                    class="bg-gray-50 border border-gray-300 text-gray-900 sm:text-sm rounded-lg focus:ring-primary-600 focus:border-primary-600 block w-full p-2.5 pr-10 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500"
                                />
                                <button
                                    type="button"
                                    @click="
                                        showConfirmPassword =
                                            !showConfirmPassword
                                    "
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600 dark:text-gray-300 dark:hover:text-gray-100"
                                >
                                    <svg
                                        v-if="!showConfirmPassword"
                                        class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"
                                        />
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"
                                        />
                                    </svg>
                                    <svg
                                        v-else
                                        class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L8.464 8.464m1.414 1.414L12 12m-3.122-3.122l1.415-1.414M12 12l2.122 2.122m0 0l1.414 1.414M12 12l-2.122-2.122"
                                        />
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M3 3l18 18"
                                        />
                                    </svg>
                                </button>
                            </div>
                            <p
                                v-if="
                                    password &&
                                    confirmPassword &&
                                    password !== confirmPassword
                                "
                                class="mt-1 text-sm text-red-600 dark:text-red-400"
                            >
                                Passwords do not match
                            </p>
                        </div>
                        <div>
                            <label
                                class="block mb-1 sm:mb-2 text-sm font-medium text-gray-900 dark:text-white"
                            >
                                Clear Selfie, School ID, or Valid ID
                            </label>
                            <p
                                class="mb-1 sm:mb-2 text-xs text-gray-500 dark:text-gray-400"
                            >
                                Upload one of the following: a clear selfie, your
                                school ID, or any government-issued ID.
                            </p>
                            <label
                                class="flex items-center justify-center w-full p-2.5 sm:p-4 border-2 border-dashed rounded-lg cursor-pointer border-gray-300 dark:border-gray-600 hover:border-blue-500 dark:hover:border-blue-400 transition-colors"
                            >
                                <span
                                    class="text-sm text-gray-500 dark:text-gray-400"
                                >
                                    {{
                                        validIdName
                                            ? "✓ " + validIdName
                                            : "Click to upload (JPG, PNG)"
                                    }}
                                </span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    class="hidden"
                                    @change="onFileChange"
                                />
                            </label>
                        </div>
                        <button
                            type="submit"
                            :disabled="!isFormValid || submitting"
                            class="w-full text-white font-medium rounded-lg text-sm px-5 py-2.5 text-center transition-colors duration-200"
                            :class="
                                isFormValid && !submitting
                                    ? 'bg-blue-600 hover:bg-blue-700 focus:ring-4 focus:outline-none focus:ring-blue-300 dark:bg-blue-600 dark:hover:bg-blue-700 dark:focus:ring-blue-800'
                                    : 'bg-gray-400 cursor-not-allowed'
                            "
                        >
                            {{
                                submitting
                                    ? "Creating account..."
                                    : "Create an account"
                            }}
                        </button>
                    </form>

                    <div class="space-y-2 sm:space-y-4">
                        <div class="flex items-center gap-3">
                            <div
                                class="flex-1 h-px bg-gray-200 dark:bg-gray-700"
                            ></div>
                            <span
                                class="text-sm text-gray-500 dark:text-gray-400"
                                >Already have an account?</span
                            >
                            <div
                                class="flex-1 h-px bg-gray-200 dark:bg-gray-700"
                            ></div>
                        </div>
                        <RouterLink
                            to="/"
                            class="block w-full text-center font-medium rounded-lg text-sm px-5 py-2.5 border border-green-600 text-green-700 hover:bg-green-50 focus:ring-4 focus:outline-none focus:ring-green-200 dark:border-green-500 dark:text-green-400 dark:hover:bg-gray-700 dark:focus:ring-green-800 transition-colors duration-200"
                        >
                            Log in
                        </RouterLink>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<script>
import axios from "axios";

export default {
    data() {
        return {
            name: "",
            full_name: "",
            password: "",
            confirmPassword: "",
            showPassword: false,
            showConfirmPassword: false,
            validId: null,
            validIdName: "",
            submitting: false,
            feeRequired: false, // registration fee is ON
        };
    },
    mounted() {
        this.fetchFeeInfo();
    },
    computed: {
        usernameError() {
            const u = this.name;
            if (u.length === 0) return "";
            if (/\s/.test(u)) return "Username cannot contain spaces.";
            if (u.includes("@")) return "Don't use your email as a username.";
            if (!/^[A-Za-z0-9]+$/.test(u))
                return "Only letters and numbers are allowed.";
            if (u.length < 4)
                return `Username must be at least 4 characters (${u.length}/4).`;
            return "";
        },
        isFormValid() {
            return (
                this.name.length >= 4 &&
                !this.usernameError &&
                this.full_name.trim() !== "" &&
                this.password.length >= 8 &&
                this.password === this.confirmPassword &&
                this.validId !== null
            );
        },
    },
    methods: {
        async fetchFeeInfo() {
            try {
                const { data } = await axios.get("/api/registration-info");
                this.feeRequired = !!data.fee_enabled;
            } catch (e) {
                // Signing up still works: the success message says the exact fee
            }
        },

        async onFileChange(e) {
            const file = e.target.files[0];
            if (!file) return;
            this.validId = null;
            this.validIdName = "";
            try {
                this.validId = await this.compressImage(file);
            } catch (err) {
                this.validId = file; // fallback: send original
            }
            this.validIdName = file.name;
        },
        compressImage(file, maxSize = 1600, quality = 0.8) {
            return new Promise((resolve, reject) => {
                const img = new Image();
                const url = URL.createObjectURL(file);
                img.onload = () => {
                    let { width, height } = img;
                    if (width > maxSize || height > maxSize) {
                        const scale = maxSize / Math.max(width, height);
                        width = Math.round(width * scale);
                        height = Math.round(height * scale);
                    }
                    const canvas = document.createElement("canvas");
                    canvas.width = width;
                    canvas.height = height;
                    canvas.getContext("2d").drawImage(img, 0, 0, width, height);
                    canvas.toBlob(
                        (blob) => {
                            URL.revokeObjectURL(url);
                            if (!blob)
                                return reject(new Error("Compression failed"));
                            resolve(
                                new File([blob], "valid_id.jpg", {
                                    type: "image/jpeg",
                                }),
                            );
                        },
                        "image/jpeg",
                        quality,
                    );
                };
                img.onerror = () => {
                    URL.revokeObjectURL(url);
                    reject(new Error("Cannot read image"));
                };
                img.src = url;
            });
        },
        signup() {
            if (this.usernameError || this.name.length < 4) {
                alert(
                    this.usernameError ||
                        "Username must be at least 4 characters.",
                );
                return;
            }
            if (this.password !== this.confirmPassword) {
                alert("Passwords do not match!");
                return;
            }
            if (this.password.length < 8) {
                alert("Password must be at least 8 characters!");
                return;
            }
            if (!this.validId) {
                alert("Please upload a clear selfie, school ID, or valid ID.");
                return;
            }

            if (this.submitting) return;
            this.submitting = true;

            const data = new FormData();
            data.append("name", this.name);
            data.append("full_name", this.full_name);
            data.append("password", this.password);
            data.append("password_confirmation", this.confirmPassword);
            data.append("valid_id", this.validId);

            axios
                .post("/signup", data, {
                    headers: { "Content-Type": "multipart/form-data" },
                })
                .then(({ data }) => {
                    alert(
                        data.message ||
                            "Account created successfully! Please wait for admin approval before you can access the system.",
                    );
                    this.$router.push("/");
                })
                .catch((err) => {
                    console.error("Signup failed", err);

                    // Handle specific error messages from Laravel validation
                    if (
                        err.response &&
                        err.response.data &&
                        err.response.data.errors
                    ) {
                        const errors = err.response.data.errors;
                        let errorMessage = "Signup failed:\n";

                        Object.keys(errors).forEach((key) => {
                            errorMessage += `• ${errors[key][0]}\n`;
                        });

                        alert(errorMessage);
                    } else {
                        alert("Signup failed. Please try again.");
                    }
                })
                .finally(() => {
                    this.submitting = false;
                });
        },
    },
};
</script>
