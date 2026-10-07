# Vue Code Style Guidelines

## Pages and components (Vue / Inertia)

- Extract distinct, reusable sections such as cards, table toolbars, navigation items, and KPI tiles into components. Avoid wrappers around trivial markup or a few fields used by only one page.
- Keep page components focused on composing sections and handling page-level data, rather than large blocks of inline UI.
- When implementing a design, build only the active or enabled sections in scope. Do not implement disabled or placeholder features unless requested.
- Put genuinely shared settings (navigation definitions, defaults, feature toggles) in one shared place instead of repeating them across pages. Keep page-specific values local.
- Prefer existing Vuetify components and their props, variants, theme, and display utilities before creating custom UI. Use Tailwind utilities for layout or styling Vuetify does not provide; avoid new shadcn-vue components. Existing starter-kit components can stay until their screens are migrated.
- Use shared Vuetify theme colors and design tokens from `resources/css/app.css` for colors, spacing, radius, and typography. Add a reusable token when needed rather than scattering hard-coded hex values or one-off style declarations.

## Script and template style

Inside the script tag of Vue we follow these guidelines:

- We use only composition API with `<script setup>`.
- We use JSDoc mainly for type hints.
- We add JSDoc descriptions only when the function name does not explain the purpose clearly.
- We destructure `defineProps` and use the destructured names in both script and template.
- We avoid keeping a `props` object only to reference values as `props.someValue`.
- Write each `defineProps` option (`type`, `required`, `default`, etc.) on its own line in a multiline object.
- Use generated Wayfinder route helpers from `@/routes` or `@/actions` instead of constructing application paths by hand.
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

  Avoid formatter-style layouts with text immediately after `>` or a closing tag split onto a `</span` line. Leave a
  blank line between sibling elements when a crowded group is easier to scan that way.

- The order of the code inside the script tag is:
  - Imports
    - Vue core utilities from `vue` (`ref`, `computed`, `watch`, lifecycle hooks, etc.)
    - component
    - enums
    - composables
    - utilities
  - Define emits (using `defineEmits`)
  - Define models (using `defineModel`)
  - Define props (using `defineProps`)
  - Define component-level constants (using `const`)
  - Define component-level reactive variables (using `ref` or `reactive`)
  - Define computed properties
  - Define watchers
  - Define functions (we make use of `function` keyword instead of arrow functions for hoisting)
  - Lifecycle hooks (e.g., `onMounted`, `onUnmounted`, etc.)
