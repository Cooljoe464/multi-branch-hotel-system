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
            These data processing terms form part of the agreement between the
            hotel or group (“controller”) and HospitalityOS (“processor”) for
            the processing of personal data through the platform.
        </p>

        <h2>1. Roles</h2>
        <p>
            The controller determines the purposes and means of processing guest
            and staff data entered into the platform. The processor processes
            that data only to provide the service and as instructed by the
            controller, including through the platform’s configuration and
            features.
        </p>

        <h2>2. Scope of processing</h2>
        <ul>
            <li>
                <strong>Subject matter:</strong> provision of property
                management software and related integrations.
            </li>
            <li>
                <strong>Duration:</strong> the term of the agreement, plus the
                deletion or return period stated in it.
            </li>
            <li>
                <strong>Data types:</strong> guest and staff identity and
                contact details, reservation and stay records, folio and payment
                references, and related operational data.
            </li>
            <li>
                <strong>Data subjects:</strong> guests, prospective guests,
                staff and other individuals whose data the controller enters.
            </li>
        </ul>

        <h2>3. Processor obligations</h2>
        <ul>
            <li>Process personal data only on documented instructions.</li>
            <li>
                Ensure people authorised to process the data are bound by
                confidentiality.
            </li>
            <li>
                Implement appropriate technical and organisational measures, as
                described on our <Link href="/security">security page</Link>.
            </li>
            <li>
                Assist the controller in responding to data-subject requests and
                in meeting security, breach-notification and impact-assessment
                duties.
            </li>
            <li>
                Notify the controller without undue delay after becoming aware
                of a personal data breach.
            </li>
            <li>
                Delete or return personal data at the end of the agreement, at
                the controller’s choice, subject to legal retention
                requirements.
            </li>
        </ul>

        <h2>4. Sub-processors</h2>
        <p>
            The controller authorises the processor to engage sub-processors for
            hosting, email delivery, payments and integrations. The processor
            imposes data protection obligations on sub-processors equivalent to
            these terms, remains responsible for their performance, and will
            give notice of material changes where required so the controller can
            object.
        </p>

        <h2>5. International transfers</h2>
        <p>
            Where personal data is transferred outside the controller’s
            jurisdiction, the processor will use appropriate safeguards
            consistent with applicable data protection law.
        </p>

        <h2>6. Security incidents</h2>
        <p>
            The processor maintains incident response procedures, records
            incidents, and cooperates with the controller’s reasonable requests
            following a breach, including providing information needed for
            regulatory notifications.
        </p>

        <h2>7. Audits</h2>
        <p>
            The processor will make available information necessary to
            demonstrate compliance and allow for audits, including inspections,
            by the controller or an auditor mandated by the controller, subject
            to reasonable confidentiality and scheduling.
        </p>

        <h2>8. Liability</h2>
        <p>
            Liability under these terms is subject to the limitations in the
            agreement, except where applicable data protection law provides
            otherwise.
        </p>

        <h2>Contact</h2>
        <p>
            Data protection enquiries:
            <a href="mailto:dpo@hospitalityos.ng">dpo@hospitalityos.ng</a>.
        </p>
    </LegalShell>
</template>
