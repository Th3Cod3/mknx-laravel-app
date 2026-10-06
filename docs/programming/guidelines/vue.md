# Vue Code Style Guidelines

Inside the script tag of Vue we follow these guidelines:

- We use only composition API with `<script setup>`.
- We use JSDoc mainly for type hints.
- We add JSDoc descriptions only when the function name does not explain the purpose clearly.
- We destructure `defineProps` and use the destructured names in both script and template.
- We avoid keeping a `props` object only to reference values as `props.someValue`.
- Write each `defineProps` option (`type`, `required`, `default`, etc.) on its own line in a multiline object.
- Use named routes through `route()` instead of constructing API paths by hand.
- Wrap lifecycle callbacks in a function (`onMounted(() => { loadData(); })`) rather than passing a function reference.
- Always use braces and separate lines for `if` bodies; prefer `if`/`else` over long or nested ternaries.
- Reuse or extend the formatters in `resources/js/utils/formatter/` for display values rather than keeping formatters inside components.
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
