---
title: Keep reading Sylius metadata fully separate from drawing the terminal screen
author: Rem42
date: 2026-11-17
standing: true
id: l-e27fdf30
scope: repo
status: active
src: init-sessions
touches:
  - config/services.php
---

## Decided
- The user's brief required collection and display to be independent. This allowed collectors to be tested against real Sylius bundles and the UI to be tested on a virtual terminal.
- In the code: Layout: `src/Collector` and `src/Inspector` (extraction), `src/Tui` (widgets), `src/Command`, `src/DependencyInjection`, `config/services.php`. Do not put Sylius registry access in widgets.

_From past Claude sessions here, Nov 17._
