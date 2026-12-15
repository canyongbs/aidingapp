<!--
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Aiding App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    <https://www.canyongbs.com> or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
-->
<script setup>
    import { createMessage, getNode } from '@formkit/core';
    import { computed, defineProps, nextTick, onMounted, provide, reactive, ref, watch } from 'vue';
    import attachRecaptchaScript from '../../../app-modules/integration-google-recaptcha/resources/js/Services/AttachRecaptchaScript.js';
    import getRecaptchaToken from '../../../app-modules/integration-google-recaptcha/resources/js/Services/GetRecaptchaToken.js';
    import wizard from './FormKit/wizard';

    onMounted(async () => {
        await getForm().then(function () {
            if (formRecaptchaEnabled.value === true) {
                attachRecaptchaScript(formRecaptchaKey.value);
            }
        });
    });

    let { steps, visitedSteps, activeStep, currentStep, totalSteps, setStep, wizardPlugin } = wizard();

    const percentComplete = computed(() =>
        totalSteps.value > 0 ? Math.round((currentStep.value / totalSteps.value) * 100) : 0,
    );

    const stepProgress = ref(null);

    // Moving between steps swaps the form content in place, so bring the progress bar back into view.
    watch(activeStep, (newStep, oldStep) => {
        if (!oldStep) {
            return;
        }

        nextTick(() => {
            const element = stepProgress.value;

            if (!element) {
                return;
            }

            const offset = parseFloat(getComputedStyle(element).scrollMarginTop) || 0;

            if (element.getBoundingClientRect().top < offset) {
                element.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });

    const props = defineProps({
        entryUrl: {
            type: String,
            required: true,
        },
        preview: {
            type: String,
            default: null,
        },
    });

    provide('isPreview', props.preview === 'true' || props.preview === true);

    const data = reactive({
        steps,
        visitedSteps,
        activeStep,
        currentStep,
        totalSteps,
        percentComplete,
        plugins: [wizardPlugin],
        preparePasswordSubmit: () => {},
        setStep: (target) => () => {
            const currentStepNode = getNode(activeStep.value);

            if (currentStepNode) {
                currentStepNode.walk((node) => {
                    node.store.set(
                        createMessage({
                            key: 'submitted',
                            value: true,
                            visible: false,
                        }),
                    );
                });
            }

            if (target === 1) {
                nextTick(() => {
                    if (steps[activeStep.value].errorCount === 0 && steps[activeStep.value].blockingCount === 0) {
                        setStep(target);
                    }
                });

                return;
            }

            setStep(target);
        },
        stringify: (value) => JSON.stringify(value, null, 2),
        submitForm: async (data, node) => {
            node.clearErrors();

            if (props.preview === 'true' || props.preview === true) {
                submittedSuccess.value = true;
                return;
            }

            let recaptchaToken = null;

            if (formRecaptchaEnabled.value === true) {
                recaptchaToken = await getRecaptchaToken(formRecaptchaKey.value);
            }

            if (recaptchaToken !== null) {
                data['recaptcha-token'] = recaptchaToken;
            }

            fetch(formSubmissionUrl.value, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(data),
            })
                .then((response) => response.json())
                .then((json) => {
                    if (json.errors) {
                        node.setErrors([], json.errors);

                        return;
                    }

                    submittedSuccess.value = true;
                })
                .catch((error) => {
                    node.setErrors([error]);
                });
        },
    });

    // Enter submits the whole form, which fails while later steps are empty, so treat it as Next until the last step.
    function advanceOnEnter(event) {
        if (
            event.isComposing ||
            !(event.target instanceof HTMLInputElement) ||
            currentStep.value === totalSteps.value
        ) {
            return;
        }

        event.preventDefault();
        data.setStep(1)();
    }

    const submittedSuccess = ref(false);
    const display = ref(false);
    const formName = ref('');
    const formIsAuthenticated = ref(false);
    const formDescription = ref('');
    const formSubmissionUrl = ref('');
    const formPrimaryColor = ref('');
    const formRounding = ref('');
    const formRecaptchaEnabled = ref(false);
    const formRecaptchaKey = ref(null);
    const schema = ref([]);

    const authentication = ref({
        code: null,
        email: null,
        isRequested: false,
        requestedMessage: null,
        requestUrl: null,
        url: null,
    });

    async function getForm() {
        await fetch(props.entryUrl)
            .then((response) => response.json())
            .then((json) => {
                if (json.error) {
                    throw new Error(json.error);
                }

                formName.value = json.name;
                formDescription.value = json.description;
                schema.value = json.schema;
                formIsAuthenticated.value = json.is_authenticated ?? false;
                formSubmissionUrl.value = json.submission_url ?? null;
                formPrimaryColor.value = json.primary_color;
                authentication.value.requestUrl = json.authentication_url ?? null;

                formRecaptchaEnabled.value = json.recaptcha_enabled ?? false;
                formRecaptchaKey.value = json.recaptcha_site_key ?? null;

                if ((props.preview === 'true' || props.preview === true) && !json.authentication_url) {
                    formSubmissionUrl.value = 'preview-mode';
                }

                formRounding.value = {
                    none: {
                        sm: '0px',
                        default: '0px',
                        md: '0px',
                        lg: '0px',
                        full: '0px',
                    },
                    sm: {
                        sm: '0.125rem',
                        default: '0.25rem',
                        md: '0.375rem',
                        lg: '0.5rem',
                        full: '9999px',
                    },
                    md: {
                        sm: '0.25rem',
                        default: '0.375rem',
                        md: '0.5rem',
                        lg: '0.75rem',
                        full: '9999px',
                    },
                    lg: {
                        sm: '0.375rem',
                        default: '0.5rem',
                        md: '0.75rem',
                        lg: '1rem',
                        full: '9999px',
                    },
                    full: {
                        sm: '9999px',
                        default: '9999px',
                        md: '9999px',
                        lg: '9999px',
                        full: '9999px',
                    },
                }[json.rounding ?? 'md'];

                display.value = true;
            })
            .catch((error) => {
                console.error(`Aiding App Embed Service Request Form ${error}`);
            });
    }

    async function authenticate(formData, node) {
        node.clearErrors();

        if (props.preview === 'true' || props.preview === true) {
            formSubmissionUrl.value = 'preview-mode';
            return;
        }

        if (authentication.value.isRequested) {
            fetch(authentication.value.url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    code: formData.code,
                }),
            })
                .then((response) => response.json())
                .then((json) => {
                    if (json.errors) {
                        node.setErrors([], json.errors);

                        return;
                    }

                    if (json.is_expired) {
                        node.setErrors(['The authentication code expires after 24 hours. Please authenticate again.']);

                        authentication.value.isRequested = false;
                        authentication.value.requestedMessage = null;

                        return;
                    }

                    if (!json.submission_url) {
                        node.setErrors([json.message]);

                        return;
                    }

                    formSubmissionUrl.value = json.submission_url;
                })
                .catch((error) => {
                    node.setErrors([error]);
                });

            return;
        }

        fetch(authentication.value.requestUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                email: formData.email,
            }),
        })
            .then((response) => response.json())
            .then((json) => {
                if (json.errors) {
                    node.setErrors([], json.errors);

                    return;
                }

                if (!json.authentication_url) {
                    node.setErrors([json.message]);

                    return;
                }

                authentication.value.isRequested = true;
                authentication.value.requestedMessage = json.message;
                authentication.value.url = json.authentication_url;
            })
            .catch((error) => {
                node.setErrors([error]);
            });
    }
</script>

<template>
    <div
        :style="{
            '--primary-50': formPrimaryColor[50],
            '--primary-100': formPrimaryColor[100],
            '--primary-200': formPrimaryColor[200],
            '--primary-300': formPrimaryColor[300],
            '--primary-400': formPrimaryColor[400],
            '--primary-500': formPrimaryColor[500],
            '--primary-600': formPrimaryColor[600],
            '--primary-700': formPrimaryColor[700],
            '--primary-800': formPrimaryColor[800],
            '--primary-900': formPrimaryColor[900],
            '--rounding-sm': formRounding.sm,
            '--rounding': formRounding.default,
            '--rounding-md': formRounding.md,
            '--rounding-lg': formRounding.lg,
            '--rounding-full': formRounding.full,
        }"
        class="font-sans"
    >
        <div class="prose max-w-none" v-if="display && !submittedSuccess">
            <div
                v-if="props.preview === 'true' || props.preview === true"
                style="
                    background: #f9fafb;
                    border: 1px solid #e5e7eb;
                    border-radius: 0.375rem;
                    padding: 1rem;
                    margin-bottom: 1.5rem;
                "
                class="preview-banner"
            >
                <p style="font-size: 0.875rem; font-weight: 600; color: #374151; margin: 0">
                    Preview Mode - This is only a preview of your form. Nothing will be saved.
                </p>
            </div>

            <h1>
                {{ formName }}
            </h1>

            <p>
                {{ formDescription }}
            </p>

            <div v-if="!formSubmissionUrl">
                <FormKit type="form" @submit="authenticate" v-model="authentication">
                    <FormKit
                        type="email"
                        label="Your email address"
                        name="email"
                        validation="required|email"
                        validation-visibility="submit"
                        :disabled="authentication.isRequested"
                    />

                    <p v-if="authentication.requestedMessage" class="text-sm">
                        {{ authentication.requestedMessage }}
                    </p>

                    <FormKit
                        type="otp"
                        digits="6"
                        label="Authentication code"
                        name="code"
                        help="We’ve sent a code to your email address."
                        validation="required"
                        validation-visibility="submit"
                        v-if="authentication.isRequested"
                    />
                </FormKit>
            </div>

            <div
                v-if="formSubmissionUrl"
                class="service-request-form min-w-0 space-y-6"
                @keydown.enter="advanceOnEnter"
            >
                <p v-if="formIsAuthenticated || !(props.preview === 'true' || props.preview === true)" class="text-sm">
                    Signed in as <strong>{{ authentication.email }}</strong>
                </p>

                <div
                    v-if="totalSteps > 1"
                    ref="stepProgress"
                    class="not-prose mb-6 scroll-mt-24 border-b border-gray-200 pb-6"
                >
                    <div class="mb-2 flex items-center justify-between" aria-live="polite">
                        <span class="text-sm font-bold text-gray-900">
                            Step {{ currentStep }} of {{ totalSteps }}
                        </span>
                        <span class="text-sm text-gray-500">{{ percentComplete }}% complete</span>
                    </div>
                    <div
                        class="h-2 w-full rounded-full bg-gray-200"
                        role="progressbar"
                        aria-label="Form progress"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-valuenow="percentComplete"
                    >
                        <div
                            class="h-2 rounded-full bg-primary-600 transition-all"
                            :style="{ width: `${percentComplete}%` }"
                        ></div>
                    </div>
                </div>

                <FormKitSchema :schema="schema" :data="data" />
            </div>
        </div>

        <div v-if="submittedSuccess" class="flex justify-center items-center w-full">
            <h2
                v-if="props.preview === 'true' || props.preview === true"
                class="text-xl font-bold mb-2 text-center"
                style="text-align: center; margin: 0 auto; display: block; width: 100%"
            >
                This was only a preview. Your data has not been submitted.
            </h2>
            <h1 v-else class="text-2xl font-bold mb-2 text-center">Thank you, your submission has been received.</h1>
        </div>
    </div>
</template>
