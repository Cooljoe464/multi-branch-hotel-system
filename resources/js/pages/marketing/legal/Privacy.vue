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
            This policy explains what personal data HospitalityOS collects, why
            we collect it, and the choices available to you. It applies to the
            public website and to the HospitalityOS platform used by hotels.
        </p>

        <h2>Who we are</h2>
        <p>
            HospitalityOS provides property management software to hotels and
            hotel groups. In this policy, “we”, “us” and “HospitalityOS” refer
            to the operating entity named in your service agreement. Where a
            hotel uses the platform to process guest data, that hotel is the
            data controller and we act as its processor under the data
            processing terms.
        </p>

        <h2>Data we collect</h2>
        <ul>
            <li>
                <strong>Demo and sales enquiries:</strong> your name, work
                email, phone number, hotel or group name, property and room
                counts, preferred billing interval and any message you send us.
            </li>
            <li>
                <strong>Account data:</strong> staff names, work email
                addresses, roles and authentication metadata for people using
                the platform.
            </li>
            <li>
                <strong>Guest data processed on behalf of hotels:</strong>
                reservation, stay, folio and contact details that a hotel enters
                or collects through the platform, including through the guest
                portal.
            </li>
            <li>
                <strong>Usage and device data:</strong> pages viewed on the
                public site, approximate region, browser type, and — only with
                your consent — analytics identifiers from Google Analytics.
            </li>
        </ul>

        <h2>Why we use it</h2>
        <ul>
            <li>To respond to demo requests and provide the service.</li>
            <li>To operate, secure and support the platform.</li>
            <li>To meet legal, tax and accounting obligations.</li>
            <li>
                To understand which pages and features are useful, where you
                have consented to analytics.
            </li>
        </ul>

        <h2>Legal bases</h2>
        <p>
            Where applicable law requires a legal basis, we rely on: performance
            of a contract (providing the service), legitimate interests
            (securing and improving the service), consent (analytics cookies and
            marketing where required), and legal obligation (tax and accounting
            records).
        </p>

        <h2>Analytics and cookies</h2>
        <p>
            The public site loads Google Analytics only after you accept
            analytics. Before that, Google Analytics scripts are not loaded and
            no analytics cookies are set. You can change your choice at any time
            using the “Cookie settings” link in the footer. Essential cookies
            required for authentication and security are always set.
        </p>

        <h2>Sharing</h2>
        <p>
            We share data with service providers who help us run the platform —
            hosting, email delivery, payments, and integrations a hotel chooses
            to enable, such as channel managers, accounting systems, payment
            processors and door-lock providers. We do not sell personal data. We
            may disclose data where required by law or to protect the rights and
            safety of guests, hotels or the public.
        </p>

        <h2>Retention</h2>
        <p>
            Demo enquiries are kept for as long as needed to follow up and for
            our records of the sales relationship. Hotel and guest data is
            retained according to the hotel’s instructions and applicable
            record-keeping requirements, then deleted or anonymised.
        </p>

        <h2>Your rights</h2>
        <p>
            Depending on where you live, you may have the right to access,
            correct, delete, restrict or object to processing of your personal
            data, and to data portability. To exercise these rights, contact us
            using the details below. If your request concerns data a hotel
            entered into the platform, we will refer it to that hotel as the
            controller.
        </p>

        <h2>Security</h2>
        <p>
            We apply encryption in transit and at rest, server-side
            authorization, audit logging, branch-level isolation and rate
            limiting. See our
            <Link href="/security">security and trust</Link> page for the
            controls in place.
        </p>

        <h2>International transfers</h2>
        <p>
            We may process data in countries other than yours. Where we do, we
            use appropriate safeguards consistent with applicable data
            protection law.
        </p>

        <h2>Contact</h2>
        <p>
            For privacy questions, contact the team at
            <a href="mailto:privacy@hospitalityos.ng"
                >privacy@hospitalityos.ng</a
            >.
        </p>
    </LegalShell>
</template>
