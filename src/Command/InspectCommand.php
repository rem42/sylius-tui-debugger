<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Command;

use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Rem42\SyliusTuiDebugger\Inspector\SectionRegistry;
use Rem42\SyliusTuiDebugger\Inspector\YamlDumper;
use Rem42\SyliusTuiDebugger\Tui\InspectorApplication;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Completion\CompletionInput;
use Symfony\Component\Console\Completion\CompletionSuggestions;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sylius:debug:tui',
    description: 'Explore Twig Hooks, Grids, Resources, State Machines and Twig Components interactively',
    aliases: ['sylius:tui:inspect'],
)]
final class InspectCommand extends Command
{
    private const array FORMATS = ['tui', 'text', 'json'];

    public function __construct(
        private readonly SectionRegistry $sections,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('filter', InputArgument::OPTIONAL, 'Only show items whose name contains these words')
            ->addOption('section', 's', InputOption::VALUE_REQUIRED, 'Section to open or dump (hooks, grids, resources, state-machines, components)')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: tui (interactive), text or json. Defaults to tui on a terminal, text otherwise')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command opens an interactive explorer of the Sylius configuration:

                  <info>php %command.full_name%</info>

                Jump straight to a section, pre-filtered:

                  <info>php %command.full_name% --section=grids order</info>

                Without a terminal (CI, pipes) or with <comment>--format</comment>, it prints the same data:

                  <info>php %command.full_name% --section=hooks --format=json product.update</info>

                Keys: <comment>←/→</comment> tabs, <comment>Enter</comment> open, <comment>↑/↓</comment> navigate, <comment>/</comment> filter,
                <comment>Space</comment> fold/unfold, <comment>Esc</comment> back, <comment>F6</comment> switch pane, <comment>q</comment> quit.
                HELP);
    }

    public function complete(CompletionInput $input, CompletionSuggestions $suggestions): void
    {
        if ($input->mustSuggestOptionValuesFor('section')) {
            $suggestions->suggestValues($this->sections->ids());
        }

        if ($input->mustSuggestOptionValuesFor('format')) {
            $suggestions->suggestValues(self::FORMATS);
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var string|null $sectionId */
        $sectionId = $input->getOption('section');
        /** @var string|null $format */
        $format = $input->getOption('format');
        /** @var string $filter */
        $filter = $input->getArgument('filter') ?? '';

        $format ??= $input->isInteractive() && $this->isTerminal($output) ? 'tui' : 'text';

        if (! \in_array($format, self::FORMATS, true)) {
            $io->error(\sprintf('Unknown format "%s". Available: %s.', $format, implode(', ', self::FORMATS)));

            return self::INVALID;
        }

        $sections = $this->sections->all();
        if ($sections === []) {
            $io->warning('Nothing to inspect: none of the supported packages (Twig Hooks, Grid, Resource, Workflow, Twig Component) is enabled.');

            return self::SUCCESS;
        }

        if ($sectionId !== null && $this->sections->get($sectionId) === null) {
            $io->error(\sprintf('Unknown section "%s". Available: %s.', $sectionId, implode(', ', $this->sections->ids())));

            return self::INVALID;
        }

        if ($format === 'tui') {
            if (! $this->isTerminal($output)) {
                $io->error('The interactive explorer needs a terminal. Use --format=text or --format=json.');

                return self::FAILURE;
            }

            new InspectorApplication($sections, initialSection: $sectionId, initialFilter: $filter)->run();

            return self::SUCCESS;
        }

        $selected = $sectionId !== null ? array_filter($sections, static fn (InspectorSectionInterface $s): bool => $s->getId() === $sectionId) : $sections;

        $data = [];
        foreach ($selected as $section) {
            $data[$section->getId()] = array_values(array_filter(
                $section->getItems(),
                static fn (InspectableItem $item): bool => self::matches($item, $filter),
            ));
        }

        if ($format === 'json') {
            $output->writeln((string) json_encode(
                array_map(static fn (array $items): array => array_map(static fn (InspectableItem $item): array => $item->toArray(), $items), $data),
                \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PARTIAL_OUTPUT_ON_ERROR,
            ));

            return self::SUCCESS;
        }

        foreach ($selected as $section) {
            $items = $data[$section->getId()];
            $io->section(\sprintf('%s (%d)', $section->getLabel(), \count($items)));

            foreach ($items as $item) {
                $output->writeln(\sprintf('<info>%s</info>%s', $item->label, $item->badge !== null ? ' <comment>[' . $item->badge . ']</comment>' : ''));
                foreach ($item->sections as $detail) {
                    $output->writeln('  <fg=cyan>' . $detail->summary() . '</>');
                    foreach (YamlDumper::dump($detail->data, 4) as $line) {
                        $output->writeln($line, OutputInterface::OUTPUT_RAW);
                    }
                }
                $output->writeln('');
            }
        }

        return self::SUCCESS;
    }

    private static function matches(InspectableItem $item, string $filter): bool
    {
        $haystack = mb_strtolower($item->label . ' ' . $item->badge);
        foreach (explode(' ', mb_strtolower($filter)) as $term) {
            if ($term !== '' && ! str_contains($haystack, $term)) {
                return false;
            }
        }

        return true;
    }

    private function isTerminal(OutputInterface $output): bool
    {
        return \defined('STDIN') && stream_isatty(\STDIN)
            && $output instanceof StreamOutput && stream_isatty($output->getStream());
    }
}
