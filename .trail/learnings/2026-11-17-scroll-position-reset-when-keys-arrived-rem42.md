---
title: Scroll position reset when keys arrived faster than screen redraws
author: Rem42
date: 2026-11-17
standing: true
id: l-4ae24fab
scope: repo
status: active
src: init-sessions
---

## Watch out
- The keep-focused-block-visible logic ran against stale layout when input outpaced frames, so scrolling jumped back. It was found through a failing scroll test and then fixed.
- In the code: In the TUI detail pane, do not recompute scroll from the focused block before a frame has been rendered. Test scrolling by sending many keys quickly on the virtual terminal.

_From past Claude sessions here, Nov 17._
