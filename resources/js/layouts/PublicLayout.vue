<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import AppearanceMenu from '@/components/AppearanceMenu.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dashboard, home, login, register } from '@/routes';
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
          <VBtn href="https://mknx-jiujitsu.nl/schedule/" variant="text" color="primary" rounded="lg">Schedule</VBtn>

          <VBtn href="https://mknx-jiujitsu.nl/membership/" variant="text" color="primary" rounded="lg">
            Membership
          </VBtn>

          <Link v-if="$page.props.auth.user" :as="VBtn" :href="dashboard()" variant="text" rounded="lg" color="primary">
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
            <VBtn href="https://mknx-jiujitsu.nl/schedule/" variant="text" color="primary" block> Schedule </VBtn>

            <VBtn href="https://mknx-jiujitsu.nl/membership/" variant="text" color="primary" block> Membership </VBtn>

            <VDivider class="my-2" />

            <Link
              v-if="$page.props.auth.user"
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
          </VList>
        </VMenu>

        <AppearanceMenu />
      </VContainer>
    </VAppBar>

    <VMain id="main">
      <slot />
    </VMain>
  </VApp>
</template>
