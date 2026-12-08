<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
    invite: {
        token: string;
        email: string;
        branch: string | null;
        role: string | null;
        status: string;
        expires_at: string | null;
    } | null;
    error?: string | null;
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: 'Accept your invitation',
        description:
            'Enter your details to accept the invitation and join the property workspace.',
    },
});
</script>

<template>
    <Head title="Invite acceptance" />

    <div class="flex flex-col gap-6">
        <div
            v-if="error"
            class="border-destructive/40 bg-destructive/10 text-destructive rounded-lg border p-4 text-sm"
        >
            {{ error }}
        </div>

        <template v-if="invite">
            <div class="text-muted-foreground mb-4 text-sm">
                You have been invited to join
                <span class="text-foreground font-medium">{{
                    invite.branch ?? 'a property'
                }}</span>
                with the role of {{ invite.role ?? 'Front Desk' }}. The
                invitation expires on
                {{
                    invite.expires_at
                        ? new Date(invite.expires_at).toLocaleDateString()
                        : 'soon'
                }}.
            </div>

            <Form
                v-bind="store.form()"
                :reset-on-success="['password', 'password_confirmation']"
                v-slot="{ errors, processing }"
                class="flex flex-col gap-6"
            >
                <input
                    v-if="invite"
                    type="hidden"
                    name="invite"
                    :value="invite.token"
                />

                <div class="grid gap-6">
                    <div class="grid gap-2">
                        <Label for="name">Full name</Label>
                        <Input
                            id="name"
                            type="text"
                            name="name"
                            required
                            autofocus
                            :tabindex="1"
                            autocomplete="name"
                            placeholder="Full name"
                        />
                        <InputError :message="errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            required
                            :tabindex="2"
                            autocomplete="email"
                            placeholder="email@example.com"
                        />
                        <InputError :message="errors.email" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password">Password</Label>
                        <PasswordInput
                            id="password"
                            name="password"
                            required
                            :tabindex="3"
                            autocomplete="new-password"
                            placeholder="Password"
                            :passwordrules="passwordRules"
                        />
                        <InputError :message="errors.password" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password_confirmation"
                            >Confirm password</Label
                        >
                        <PasswordInput
                            id="password_confirmation"
                            name="password_confirmation"
                            required
                            :tabindex="4"
                            autocomplete="new-password"
                            placeholder="Confirm password"
                            :passwordrules="passwordRules"
                        />
                        <InputError :message="errors.password_confirmation" />
                    </div>

                    <Button
                        type="submit"
                        class="mt-2 w-full"
                        :tabindex="5"
                        :disabled="processing"
                        data-test="register-user-button"
                    >
                        <Spinner v-if="processing" class="mr-2" />
                        Accept invitation
                    </Button>
                </div>
            </Form>

            <div class="text-muted-foreground text-center text-sm">
                Already have an account?
                <TextLink
                    :href="login()"
                    class="underline underline-offset-4"
                    :tabindex="6"
                    >Log in</TextLink
                >
            </div>
        </template>

        <div v-else class="text-muted-foreground text-center text-sm">
            {{ error ?? 'An invitation is required to create an account.' }}
        </div>
    </div>
</template>
