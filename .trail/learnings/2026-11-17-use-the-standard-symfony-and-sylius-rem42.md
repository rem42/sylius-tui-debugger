---
title: "Use the standard Symfony and Sylius bundle folder layout, not a custom one"
author: Rem42
date: 2026-11-17
standing: true
id: l-e16a5efb
scope: repo
status: active
src: init-sessions
---

## Decided
- The user suggested following the Sylius convention as more standard. The bundle was laid out accordingly.
- In the code: Bundle `rem42/sylius-tui-debugger`: `src/Command`, `src/Collector`, `src/Inspector`, `src/Tui`, `src/DependencyInjection`, `config/` at root, `tests/`. Test fixtures live next to the test kernel because PSR-4 paths must match.

_From past Claude sessions here, Nov 17._
