---
title: Syntax highlighting in the YAML panel wrongly colored the space before a value
author: Rem42
date: 2026-11-17
standing: true
id: l-0b58cef1
scope: repo
status: active
src: init-sessions
touches:
  - "src/Tui/Widget/YamlWidget.php#YamlWidget.postRender"
---

## Watch out
- A test showed the highlighter colored the space before `false`. Wrapping was correct, so the fix was in the highlighting widget.
- In the code: YAML panel highlighting is done in `postRender`; the highlight range must start at the token, not the preceding space. A test covers wrapping and highlighting.

_From past Claude sessions here, Nov 17._
