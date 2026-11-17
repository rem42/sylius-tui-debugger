<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\Integration;

use Rem42\SyliusTuiDebugger\Tests\App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandCompletionTester;
use Symfony\Component\Console\Tester\CommandTester;

final class InspectCommandTest extends KernelTestCase
{
    public function testItPrintsTextWithoutATerminal(): void
    {
        $tester = $this->tester();
        $tester->execute([], [
            'interactive' => false,
        ]);

        $tester->assertCommandIsSuccessful();
        $output = $tester->getDisplay();
        self::assertStringContainsString('Twig Hooks (2)', $output);
        self::assertStringContainsString('app_book [doctrine/orm]', $output);
        self::assertStringContainsString('order_checkout [state_machine]', $output);
        self::assertStringContainsString('Fields (2)', $output);
    }

    public function testItDumpsOneFilteredSectionAsJson(): void
    {
        $tester = $this->tester();
        $tester->execute([
            'filter' => 'header',
            '--section' => 'hooks',
            '--format' => 'json',
        ]);

        $tester->assertCommandIsSuccessful();
        self::assertSame([
            'hooks' => [[
                'id' => 'app.book.index.header',
                'label' => 'app.book.index.header',
                'badge' => '1',
                'details' => [
                    'Hookables' => [
                        'title' => [
                            'template' => 'book/title.html.twig',
                            'priority' => 0,
                        ],
                    ],
                ],
            ]],
        ], json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testTheAliasWorks(): void
    {
        $application = new Application(self::bootKernel());

        self::assertSame('sylius:debug:tui', $application->find('sylius:tui:inspect')->getName());
    }

    public function testItRejectsAnUnknownSection(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute([
            '--section' => 'nope',
            '--format' => 'text',
        ]));
        self::assertStringContainsString('Available: hooks, grids, resources, state-machines, components', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    public function testItRejectsAnUnknownFormat(): void
    {
        self::assertSame(Command::INVALID, $this->tester()->execute([
            '--format' => 'xml',
        ]));
    }

    public function testTheInteractiveModeNeedsATerminal(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute([
            '--format' => 'tui',
        ]));
        self::assertStringContainsString('needs a terminal', $tester->getDisplay());
    }

    public function testItCompletesSectionsAndFormats(): void
    {
        $tester = new CommandCompletionTester(new Application(self::bootKernel())->find('sylius:debug:tui'));

        self::assertSame(['hooks', 'grids', 'resources', 'state-machines', 'components'], $tester->complete(['--section', '']));
        self::assertSame(['tui', 'text', 'json'], $tester->complete(['--format', '']));
    }

    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): Kernel
    {
        return new Kernel('test', true);
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find('sylius:debug:tui'));
    }
}
