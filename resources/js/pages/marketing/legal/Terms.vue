<script setup lang="ts">
import LegalShell from '@/components/marketing/LegalShell.vue';
import { Link } from '@inertiajs/vue3';
import type { MarketingSeo } from '@/types/marketing';

defineProps<{
    seo: MarketingSeo;
    legal: { last_updated: string };
    title: string;
}>();
</script>

<template>
    <LegalShell :seo="seo" :title="seo.title" :legal="legal">
        <p>
            These terms govern access to and use of the HospitalityOS platform
            and public website. By using the platform, the hotel or group named
            in the service agreement agrees to these terms.
        </p>

        <h2>1. The service</h2>
        <p>
            HospitalityOS provides property management software for hotels,
            including reservations, front desk, finance, housekeeping, food and
            beverage, guest experience, connectivity and portfolio features. The
            features and limits available to you are set by your subscription
            plan.
        </p>

        <h2>2. Accounts and access</h2>
        <ul>
            <li>
                You are responsible for the accuracy of account information and
                for keeping credentials secure.
            </li>
            <li>
                You must assign roles and permissions appropriate to each staff
                member and remove access promptly when someone leaves.
            </li>
            <li>
                You are responsible for activity under your accounts, except
                where caused by our breach of these terms.
            </li>
        </ul>

        <h2>3. Subscriptions and billing</h2>
        <ul>
            <li>
                Plans are billed per property in Nigerian Naira, monthly or
                annually, at the rates shown at the time of purchase.
            </li>
            <li>
                Annual billing is confirmed during onboarding and carries the
                discount then in effect.
            </li>
            <li>
                Fees are exclusive of taxes unless stated. You are responsible
                for applicable taxes, levies and duties.
            </li>
            <li>
                Subscription fees are non-refundable except where required by
                law or expressly agreed in writing.
            </li>
        </ul>

        <h2>4. Acceptable use</h2>
        <p>You must not:</p>
        <ul>
            <li>
                use the service to break the law or infringe the rights of
                others;
            </li>
            <li>
                attempt to access data belonging to another hotel or bypass
                authorization controls;
            </li>
            <li>
                reverse engineer, resell or provide the service to third parties
                except as permitted by your agreement;
            </li>
            <li>
                introduce malicious code or interfere with the service’s
                operation.
            </li>
        </ul>

        <h2>5. Guest data</h2>
        <p>
            You are the controller of guest and staff data entered into the
            platform for your property. You must collect and process that data
            lawfully and provide any notices and consents required by applicable
            law. Our processing of that data on your behalf is governed by the
            <Link href="/legal/dpa">data processing terms</Link>.
        </p>

        <h2>6. Third-party integrations</h2>
        <p>
            The platform can connect to third-party services such as channel
            managers, payment processors, accounting systems and door-lock
            providers. Those services are governed by their own terms. We are
            not responsible for third-party services, and availability may
            depend on them.
        </p>

        <h2>7. Availability and support</h2>
        <p>
            We aim to keep the service available and to maintain the resilience
            features described on our
            <Link href="/security">security page</Link>. Planned maintenance and
            support terms are set out in your service agreement. The service is
            provided on an “as available” basis except where an uptime
            commitment is expressly agreed.
        </p>

        <h2>8. Intellectual property</h2>
        <p>
            We and our licensors own the platform, including its software,
            design and documentation. You retain ownership of the data you
            enter. You grant us the rights needed to host and process that data
            to provide the service.
        </p>

        <h2>9. Suspension and termination</h2>
        <p>
            We may suspend access for non-payment, security risk, or material
            breach of these terms. Either party may terminate as set out in the
            service agreement. On termination, you may export your data within
            the period stated in the agreement, after which it may be deleted.
        </p>

        <h2>10. Liability</h2>
        <p>
            To the extent permitted by law, neither party is liable for indirect
            or consequential loss, and our aggregate liability is limited to the
            fees paid for the service in the twelve months before the claim.
            Nothing in these terms limits liability that cannot be limited by
            law.
        </p>

        <h2>11. Changes</h2>
        <p>
            We may update these terms from time to time. Material changes will
            be notified in advance where required. Continued use after the
            effective date constitutes acceptance.
        </p>

        <h2>12. Governing law</h2>
        <p>
            These terms are governed by the laws of the Federal Republic of
            Nigeria, and the courts of Nigeria have jurisdiction, unless your
            service agreement provides otherwise.
        </p>

        <h2>Contact</h2>
        <p>
            Questions about these terms:
            <a href="mailto:legal@hospitalityos.ng">legal@hospitalityos.ng</a>.
        </p>
    </LegalShell>
</template>
