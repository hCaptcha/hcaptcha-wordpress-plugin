---
apply: always
---

# hCaptcha ESLint Rules

This document mirrors the ESLint configuration actually used in this repository and clarifies how it relates to the default WordPress rules. The canonical source of truth is `eslint.config.cjs` in the project root. If this document and `eslint.config.cjs` ever disagree, `eslint.config.cjs` wins.

## Table of Contents
1. [Overview](#overview)
2. [Extends](#extends)
3. [Environments](#environments)
4. [Parser options](#parser-options)
5. [Ignored files](#ignored-files)
6. [Notes and tips](#notes-and-tips)
7. [Quick reference](#quick-reference)

---

## Overview

We rely on the official WordPress ESLint preset with formatting. React and JSX accessibility configs are excluded because this project does not use React or JSX. No custom rules or additional plugins are defined beyond the remaining preset.

---

## Extends

- `wordpress.configs['recommended-with-formatting']` — WordPress recommended rules including formatting, excluding `wordpress.configs.react` and `wordpress.configs['jsx-a11y']`.

There are no extra rule overrides in `eslint.config.cjs` at the moment.

---

## Environments

Configured globals and syntax in `eslint.config.cjs`:

- `globals.browser` — browser globals are available.
- `globals.jest` — Jest testing globals are available.
- `ecmaVersion: 2022` — enables syntax already used by the project, including optional chaining and optional catch binding.

The WordPress preset also supplies its own globals. jQuery is not added as a global in the project config.

---

## Parser options

- `sourceType: 'module'` — enables ES module syntax (`import`/`export`).

No custom parser is configured; ESLint uses its default parser.

---

## Ignored files

The following patterns are ignored by ESLint (from `eslint.config.cjs`):

- `assets/js/apps/*.js`
- `assets/js/*.min.js`

These paths typically contain third‑party or compiled/minified assets and should not be linted.

---

## Notes and tips

- Follow the WordPress coding style as enforced by the preset. Formatting rules from the preset are active.
- Use tabs for indentation at the beginning of the line, per project guidelines.
- Prefer concise arrow functions where appropriate.
- When you introduce new ecosystems (e.g., React, TypeScript, JSDoc rules, Node tooling), update `eslint.config.cjs` first and then reflect the changes here.

---

## Quick reference

- Base: WordPress recommended with formatting, without React or JSX accessibility configs; no extra custom rules.
- Globals: browser and Jest; syntax: ES2022.
- Modules: ES modules are enabled (`sourceType: module`).
- Ignore: do not lint vendor/compiled/minified JS listed above.
