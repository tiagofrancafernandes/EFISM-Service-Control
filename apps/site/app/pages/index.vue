<script setup lang="ts">
import HeroSection from '../components/HeroSection.vue';
import PillarsStrip from '../components/PillarsStrip.vue';
import FeaturesSection from '../components/FeaturesSection.vue';
import HowItWorksSection from '../components/HowItWorksSection.vue';
import AppsSection from '../components/AppsSection.vue';
import PricingSection from '../components/PricingSection.vue';
import FaqSection from '../components/FaqSection.vue';
import CtaSection from '../components/CtaSection.vue';
import { useSiteSeo } from '../composables/useSiteSeo';

useSiteSeo();
</script>

<template>
    <div>
        <HeroSection />
        <PillarsStrip />
        <FeaturesSection />
        <HowItWorksSection />
        <AppsSection />
        <PricingSection />
        <FaqSection />
        <CtaSection />
    </div>
</template>
