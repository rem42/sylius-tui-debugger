# Sylius TUI Debugger

An interactive terminal explorer for the configuration that Sylius 2 and the Sylius Stack spread across YAML, PHP attributes and services:

| Tab | What you see |
|---|---|
| **Twig Hooks** | every hook, its hookables sorted by priority (template or component, props, context, condition), nested hooks |
| **Grids** | driver & repository, fields, filters, actions (main / item / bulk…), from YAML or `#[AsGrid]` classes |
| **Resources** | model and service classes, generated routes (path, grid, template), `#[AsResource]` operations |
| **State Machines** | Symfony Workflow and winzou graphs: initial state, places, transitions, listeners (callbacks) |
| **Components** | Twig & Live components (class and anonymous), template, props, the hooks using them |

```text
╭────────────╮╭───────╮╭───────────╮╭────────────────╮╭────────────╮
│ Twig Hooks ││ Grids ││ Resources ││ State Machines ││ Components │
┴────────────┴┘       └┴───────────┴┴────────────────┴┴────────────┴──────────────────
 / order                       3/41 │ sylius_admin_order  doctrine/orm
→ sylius_admin_order                │
  sylius_admin_order_item           │ ▾ Driver & Repository
  sylius_shop_account_order         │   driver: doctrine/orm
                                    │   options:
                                    │     class: App\Entity\Order\Order
                                    │     repository:
                                    │       method: createListQueryBuilder
                                    │ ▸ Fields (8)
                                    │ ▸ Filters (6)
                                    │ ▸ Actions (4)
┌────────────────────────────────────────────────────────────────────────────────────┐
│  ▲  Up   ▼  Down   /  Filter   ↵  Details   Esc  Tabs      │  F6  Switch pane  Q  Quit │
└────────────────────────────────────────────────────────────────────────────────────┘
```

It is built on [`symfony/tui`](https://symfony.com/doc/current/tui.html) 8.2 (`TabsWidget`, `CollapsibleWidget`, `KeyBindingWidget`, `postRender()`…).

## Requirements

- PHP 8.4+
- Symfony 8.0+ (only `symfony/tui` needs 8.2; the rest of your application can stay on 8.0 / 8.1)
- Any of: `sylius/twig-hooks`, `sylius/grid-bundle`, `sylius/resource-bundle`, `symfony/workflow`, `symfony/ux-twig-component`. Each tab only shows up when its package is enabled, so the bundle also works on a bare Sylius Stack.

## Installation

```bash
composer require --dev rem42/sylius-tui-debugger
```

> [!NOTE]
> Until Symfony 8.2 is released as stable, require the beta of the TUI component explicitly
> (Composer only accepts stability flags from your own `composer.json`):
>
> ```bash
> composer require --dev rem42/sylius-tui-debugger symfony/tui:^8.2@beta
> ```

If Symfony Flex does not register it, enable the bundle in `config/bundles.php`:

```php
return [
    // ...
    Rem42\SyliusTuiDebugger\Rem42SyliusTuiDebuggerBundle::class => ['dev' => true],
];
```

## Usage

```bash
bin/console sylius:debug:tui                         # interactive explorer
bin/console sylius:debug:tui --section=grids order   # open a tab, pre-filtered
```

`sylius:tui:inspect` is an alias.

| Key | Action |
|---|---|
| `←` `→` | change tab |
| `Enter` | tabs → list → details |
| `↑` `↓` | move in the list / between blocks |
| `/` | filter the list (words are combined, `Esc` clears) |
| `Space` / `Enter` | fold / unfold a block |
| `Page Up` `Page Down` | scroll the details |
| `Esc` | go back one level |
| `F6` | switch pane |
| `q` / `Ctrl+C` | quit |

### Without a terminal

When there is no TTY (CI, pipes) or with `--format`, the same data is printed:

```bash
bin/console sylius:debug:tui --section=hooks --format=text product.update
bin/console sylius:debug:tui --section=state-machines --format=json | jq '.["state-machines"][].id'
```

## Adding your own tab

Any service implementing `InspectorSectionInterface` becomes a tab (autoconfiguration does the tagging):

```php
use Rem42\SyliusTuiDebugger\Inspector\DetailSection;
use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;

final class PaymentGatewaysSection implements InspectorSectionInterface
{
    public function __construct(private readonly array $gateways) {}

    public function getId(): string { return 'gateways'; }
    public function getLabel(): string { return 'Gateways'; }
    public function isAvailable(): bool { return [] !== $this->gateways; }

    public function getItems(): array
    {
        return array_map(
            fn (string $name, array $config) => new InspectableItem($name, $name, $config['factory'] ?? null, [
                new DetailSection('Configuration', $config, expanded: true),
            ]),
            array_keys($this->gateways),
            $this->gateways,
        );
    }
}
```

Sections are collected lazily, the first time their tab is shown, so a slow collector never delays startup. A collector that throws shows its error in its tab instead of crashing the explorer.

## How it is organized

```text
src/
├── Inspector/      # framework-free model: InspectorSectionInterface, InspectableItem, DetailSection
├── Collector/      # one section per Sylius/Symfony integration, reads the registries
├── Tui/            # InspectorApplication + widgets (SplitPane, ItemList, DetailPane, Yaml, Screen)
├── Command/        # sylius:debug:tui (interactive, text, json)
└── DependencyInjection/
```

Collectors never touch the UI and widgets never touch Sylius: the text/JSON output and the tests rely on that split.

## Development

```bash
composer install
composer test       # PHPUnit: unit, TUI (virtual terminal) and integration (real Sylius bundles)
composer analyse    # PHPStan, max level
composer cs         # Easy Coding Standard
```

> `symfony/tui` is experimental: its API may change before 8.2.0 is stable, and so may this bundle.

## License

MIT
