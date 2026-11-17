---
title: "Build the debugger on a beta Symfony terminal UI component, since no stable release exists"
author: Rem42
date: 2026-11-17
standing: true
id: l-b49810ef
scope: repo
status: active
src: init-sessions
---

## Decided
- The full-screen explorer relies on a terminal UI component that only exists as a second beta. Before committing, the agent checked that every widget the user described really exists in it.
- In the code: Package is `symfony/tui` 8.2 (BETA2 only). Widgets used: TabsWidget, CollapsibleWidget, KeyBindingWidget, attachChild(), postRender(), walkCells(). Re-check APIs when upgrading beyond BETA2.

_From past Claude sessions here, Nov 17._
