# Vue Code Style Guidelines

## Pages and components (Vue / Inertia)

- Organize Inertia pages under `resources/js/pages/{domain}/`, matching the domain folder of the controller that renders them under `app/Http/Controllers/{Domain}/`. Use lowercase domain folders and PascalCase page filenames. Shared components remain organized by their own responsibility and domain.
- Keep Vue components out of the `components/` root. Group domain-specific components under their domain (for example, `auth/`), and use responsibility folders such as `cards/{domain}/`, `forms/{domain}/`, `modals/{domain}/`, `navigation/`, and `branding/`. Put genuinely domain-independent components in `general/`; do not use it as a catch-all for components with a clear domain or responsibility.
- Extract distinct, reusable sections such as cards, table toolbars, navigation items, and KPI tiles into components. Avoid wrappers around trivial markup or a few fields used by only one page.
- Keep page components focused on composing sections and handling page-level data, rather than large blocks of inline UI.
- For pages using `FocusLayout`, let the layout own the shell, logo, maximum width, and outer spacing. Pages own their headings, cards, and internal padding; do not add another page-level `VContainer`. Authentication pages can compose the shared `AuthCard`.
- For checkout and similar page-owned flows, keep the Inertia form and submission in the page. Extracted form sections receive data, errors, and processing state through props and use `defineModel`/`v-model` for editable values instead of creating their own checkout request flow.
- Match frontend identifier types to the backend: user/domain UUIDs are strings, while passkey IDs are numbers. Share domain types when pages and extracted components use the same data structure.
- When implementing a design, build only the active or enabled sections in scope. Do not implement disabled or placeholder features unless requested.
- Put genuinely shared settings (navigation definitions, defaults, feature toggles) in one shared place instead of repeating them across pages. Keep page-specific values local.
- Prefer existing Vuetify components and their props, variants, and theme before creating custom UI. Use Tailwind utilities for layout or styling Vuetify does not provide; avoid new shadcn-vue components. Existing starter-kit components can stay until their screens are migrated.
- Use shared Vuetify theme colors and design tokens from `resources/css/app.css` for colors, spacing, radius, and typography. Add a reusable token when needed rather than scattering hard-coded hex values or one-off style declarations.
- Vuetify utility classes and its color pack are disabled in this project. Do not rely on helpers such as `align-start` or named palette classes for layout or colors. Use component props, existing Tailwind utilities, or narrowly scoped CSS when necessary. Fixed-contrast content such as QR codes can use an explicit white background and black foreground.
- Let card titles and descriptions wrap when their full text is needed. Do not rely on the default single-line, ellipsis-truncated `VCardItem` title/subtitle display for instructional text.

## Script and template style

Inside the script tag of Vue we follow these guidelines:

- We use only the Composition API with TypeScript: `<script setup lang="ts">`.
- Use TypeScript types for type annotations instead of JSDoc.
- Destructure only the props used in `<script setup>`. Props used only in the template can be referenced directly without destructuring.
- Write each prop on its own line in type-based `defineProps<{ ... }>()` declarations. For inline object types, write each object property on its own line, including nested object properties. When using runtime object declarations, write each prop option (`type`, `required`, `default`, etc.) on its own line.
- Use generated Wayfinder helpers from `@/wayfinder/routes/` or `@/wayfinder/App/Http/Controllers/` and import generated types from `@/wayfinder/types`.
- Wrap lifecycle callbacks in a function (`onMounted(() => { loadData(); })`) rather than passing a function reference.
- Always use braces and separate lines for `if` bodies; prefer `if`/`else` over long or nested ternaries.
- Keep reusable display formatters in a shared utility module under `resources/js/lib/` rather than duplicating them in components.
- In templates, place text on its own line between opening and closing tags when an element is multiple lines:

  ```vue
  <span>
    This is a long text that is easier to read when it is on its own line
    between the opening and closing tags of the span element.
  </span>
  ```

  Avoid formatter-style layouts with text immediately after `>` or a closing tag split onto a `</span` line.

- Leave one blank line between sibling elements in templates to make the markup easier to read.

- The order of the code inside the script tag is:
  - Imports
    - Vue core utilities from `vue` (`ref`, `computed`, `watch`, lifecycle hooks, etc.)
    - component
    - enums
    - composables
    - utilities
  - Define emits (using `defineEmits`)
  - Define component options (using `defineOptions`)
  - Define models (using `defineModel`)
  - Define props (using `defineProps`)
  - Define component-level constants (using `const`)
  - Define component-level reactive variables (using `ref` or `reactive`)
  - Define computed properties
  - Define watchers
  - Define functions (we make use of `function` keyword instead of arrow functions for hoisting)
  - Lifecycle hooks (e.g., `onMounted`, `onUnmounted`, etc.)
