<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import AppLogoIcon from '@/components/AppLogoIcon.vue';

// TODO: Those links have to be generated from the routes, but for now we can hardcode them.
const trialClassUrl = 'https://mknx-jiujitsu.nl/trial-class/';
const scheduleUrl = 'https://mknx-jiujitsu.nl/schedule/';
const membershipUrl = 'https://mknx-jiujitsu.nl/membership/';
</script>

<template>
  <Head title="Brazilian Jiu-Jitsu in The Hague">
    <meta
      name="description"
      content="Discover MKNX Jiu-Jitsu, a Brazilian Jiu-Jitsu school in The Hague city centre. Explore training for beginners, intermediate and advanced students."
    />
  </Head>

  <div>
    <section class="relative isolate overflow-hidden bg-background text-foreground" aria-labelledby="welcome-title">
      <div
        class="pointer-events-none absolute -top-40 right-[-12rem] size-[34rem] rounded-full border-[6rem] border-primary/10 dark:border-primary/20"
        aria-hidden="true"
      />
      <div
        class="pointer-events-none absolute bottom-[-18rem] left-[-12rem] size-[36rem] rounded-full bg-primary/8 blur-3xl dark:bg-primary/20"
        aria-hidden="true"
      />

      <VContainer
        class="relative z-10 flex min-h-[calc(100svh-var(--v-layout-top))] max-w-6xl flex-col justify-center px-5 py-12 sm:px-6 sm:py-20 md:py-28"
      >
        <div class="grid items-center gap-9 sm:gap-12 md:grid-cols-[1.1fr_0.9fr] md:gap-10 lg:gap-16">
          <div>
            <p
              class="mb-5 flex flex-wrap items-center gap-2 font-mono text-[11px] font-bold tracking-[0.12em] text-primary uppercase sm:mb-6 sm:gap-3 sm:text-xs sm:tracking-[0.22em]"
            >
              <span class="h-px w-8 bg-current" aria-hidden="true" />
              Brazilian Jiu-Jitsu · Den Haag
            </p>

            <h1
              id="welcome-title"
              class="max-w-2xl text-[clamp(2.2rem,9vw,3.25rem)] leading-[1.03] font-black tracking-tight uppercase sm:text-6xl lg:text-7xl"
            >
              Understand<br />
              the
              <span class="text-primary">mechanics.</span>
            </h1>

            <p class="mt-6 max-w-lg text-base leading-relaxed opacity-80 sm:mt-8 sm:text-lg">
              MKNX is a Brazilian Jiu-Jitsu school in the heart of The Hague. Come as you are, find your pace and keep
              moving forward.
            </p>

            <div class="mt-8 flex flex-col gap-3 sm:mt-10 sm:flex-row sm:flex-wrap sm:items-center sm:gap-4">
              <VBtn
                :href="trialClassUrl"
                color="primary"
                variant="flat"
                size="large"
                append-icon="mdi-arrow-up-right"
                class="w-full text-primary-foreground sm:w-auto"
              >
                Book a trial class
              </VBtn>
              <VBtn :href="scheduleUrl" variant="outlined" size="large" class="w-full text-inherit sm:w-auto">
                View the schedule
              </VBtn>
            </div>

            <p
              class="mt-8 font-mono text-[10px] tracking-[0.08em] uppercase opacity-60 sm:mt-12 sm:text-xs sm:tracking-widest"
            >
              Beginners / Intermediate / Advanced
            </p>
          </div>

          <div class="relative mx-auto w-full max-w-[17rem] sm:max-w-md md:max-w-none" aria-hidden="true">
            <div class="absolute inset-4 rotate-3 rounded-[2rem] bg-primary sm:rotate-6" />
            <div
              class="relative flex aspect-square items-center justify-center overflow-hidden rounded-[2rem] bg-brand-sand p-6 shadow-2xl shadow-brand-ink/15 sm:p-14"
            >
              <div class="absolute inset-6 rounded-full border border-brand-burgundy/20" />
              <div class="absolute inset-14 rounded-full border border-brand-burgundy/15" />
              <AppLogoIcon class="relative z-10 w-full max-w-xs drop-shadow-lg" />
            </div>
          </div>
        </div>
      </VContainer>

      <div class="relative z-10 h-2 bg-primary" aria-hidden="true" />
    </section>

    <section class="bg-surface py-14 text-foreground sm:py-20 md:py-28" aria-labelledby="join-title">
      <VContainer class="max-w-6xl px-5 text-center sm:px-6">
        <p class="mb-4 font-mono text-xs font-bold tracking-[0.22em] text-primary uppercase">See you on the mat</p>
        <h2
          id="join-title"
          class="mx-auto max-w-3xl text-3xl leading-tight font-black tracking-tight uppercase sm:text-4xl md:text-5xl"
        >
          Your first step starts here.
        </h2>
        <p class="mx-auto mt-5 max-w-xl text-base leading-relaxed opacity-75 sm:text-lg">
          Curious about Jiu-Jitsu? Join us in The Hague city centre and experience it for yourself.
        </p>
        <div class="mt-9 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:justify-center sm:gap-4">
          <VBtn
            :href="trialClassUrl"
            color="primary"
            variant="flat"
            size="large"
            append-icon="mdi-arrow-up-right"
            class="w-full text-primary-foreground sm:w-auto"
          >
            Try a class
          </VBtn>
          <VBtn :href="membershipUrl" variant="outlined" size="large" class="w-full text-inherit sm:w-auto">
            Explore memberships
          </VBtn>
        </div>
      </VContainer>
    </section>

    <footer class="bg-brand-ink py-8 text-brand-cream">
      <VContainer
        class="flex max-w-6xl flex-col gap-3 px-5 text-center text-sm sm:flex-row sm:items-center sm:justify-between sm:px-6 sm:text-left"
      >
        <span class="font-bold tracking-wider uppercase">MKNX Jiu-Jitsu</span>
        <span class="opacity-70">Brazilian Jiu-Jitsu · The Hague city centre</span>
        <span class="opacity-70">© {{ new Date().getFullYear() }} MKNX Jiu-Jitsu</span>
      </VContainer>
    </footer>
  </div>
</template>
