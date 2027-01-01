<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import ImpersonationBanner from '@/components/auth/ImpersonationBanner.vue';
import AppLogoIcon from '@/components/branding/AppLogoIcon.vue';
import AppearanceMenu from '@/components/general/AppearanceMenu.vue';

import { dashboard, home, login, membership, register, schedule } from '@/wayfinder/routes';

const page = usePage();
</script>

<template>
  <VApp>
    <VAppBar flat border color="surface" class="text-foreground">
      <VContainer class="flex w-full max-w-6xl items-center gap-2 px-4 sm:gap-4 sm:px-6">
        <Link :href="home()" class="flex items-center gap-2 text-foreground no-underline" aria-label="Home">
          <AppLogoIcon class="size-8" />

          <span class="hidden font-semibold whitespace-nowrap sm:inline">MKNX Jiu-Jitsu</span>
        </Link>

        <VSpacer />

        <nav aria-label="Primary" class="hidden items-center gap-1 text-sm md:flex">
          <Link :as="VBtn" :href="schedule()" variant="text" color="primary" rounded="lg">Schedule</Link>

          <Link :as="VBtn" :href="membership()" variant="text" color="primary" rounded="lg">Plans & passes</Link>

          <Link v-if="page.props.auth.user" :as="VBtn" :href="dashboard()" variant="text" rounded="lg" color="primary">
            Dashboard
          </Link>

          <template v-else>
            <Link :as="VBtn" :href="login()" variant="text" rounded="lg" color="primary">Log in</Link>

            <Link
              :as="VBtn"
              :href="register()"
              variant="flat"
              rounded="lg"
              color="primary"
              class="text-primary-foreground"
            >
              Register
            </Link>
          </template>
        </nav>

        <VMenu location="bottom end">
          <template #activator="{ props }">
            <VBtn v-bind="props" icon="mdi-menu" variant="text" class="md:hidden" aria-label="Open navigation" />
          </template>

          <VList nav aria-label="Mobile navigation" class="min-w-52">
            <Link :as="VBtn" :href="schedule()" variant="text" color="primary" block> Schedule </Link>

            <Link :as="VBtn" :href="membership()" variant="text" color="primary" block>Plans & passes</Link>

            <VDivider class="my-2" />

            <Link
              v-if="page.props.auth.user"
              :as="VBtn"
              :href="dashboard()"
              variant="text"
              rounded="lg"
              color="primary"
              block
            >
              Dashboard
            </Link>

            <template v-else>
              <Link :as="VBtn" :href="login()" variant="text" rounded="lg" color="primary" block>Log in</Link>

              <Link :as="VBtn" :href="register()" variant="text" rounded="lg" color="primary" block>Register</Link>
            </template>

            <VDivider class="my-2" />

            <AppearanceMenu submenu />
          </VList>
        </VMenu>
      </VContainer>
    </VAppBar>

    <VMain id="main">
      <ImpersonationBanner />

      <slot />
    </VMain>

    <footer class="bg-brand-ink py-6 text-brand-cream">
      <VContainer
        class="flex max-w-6xl flex-col items-center gap-3 px-5 text-center text-sm md:flex-row md:justify-between md:px-6 md:text-left"
      >
        <div class="grid gap-1">
          <span class="font-bold tracking-wider uppercase">MKNX Jiu-Jitsu</span>

          <span class="opacity-70">Brazilian Jiu-Jitsu · The Hague city centre</span>
        </div>

        <span class="opacity-70">© {{ new Date().getFullYear() }} MKNX Jiu-Jitsu</span>

        <div class="hidden md:block">
          <AppearanceMenu />
        </div>
      </VContainer>
    </footer>
  </VApp>
</template>
