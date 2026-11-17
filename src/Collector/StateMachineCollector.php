<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Collector;

use Rem42\SyliusTuiDebugger\Inspector\DetailSection;
use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Rem42\SyliusTuiDebugger\Inspector\Normalizer;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Collects Symfony Workflow state machines (Sylius 2 default) and winzou graphs (legacy adapter).
 */
final readonly class StateMachineCollector implements InspectorSectionInterface
{
    /**
     * @param iterable<WorkflowInterface> $workflows
     * @param array<string, mixed>        $winzouGraphs      content of the "sm.configs" parameter, when winzou is installed
     * @param list<string>                $stateMachineNames workflows declared with "type: state_machine"
     */
    public function __construct(
        private iterable $workflows = [],
        private array $winzouGraphs = [],
        private ?EventDispatcherInterface $eventDispatcher = null,
        private bool $workflowEnabled = true,
        private array $stateMachineNames = [],
    ) {
    }

    public function getId(): string
    {
        return 'state-machines';
    }

    public function getLabel(): string
    {
        return 'State Machines';
    }

    public function isAvailable(): bool
    {
        return $this->workflowEnabled || $this->winzouGraphs !== [];
    }

    public function getItems(): array
    {
        $items = [];

        foreach ($this->workflows as $workflow) {
            $items[] = $this->describeWorkflow($workflow, $this->workflowListeners($workflow));
        }

        foreach ($this->winzouGraphs as $name => $graph) {
            if (\is_array($graph)) {
                $items[] = $this->describeWinzouGraph((string) $name, $graph);
            }
        }

        usort($items, static fn (InspectableItem $a, InspectableItem $b): int => $a->label <=> $b->label);

        return $items;
    }

    /**
     * @param array<string, list<string>> $listeners
     */
    private function describeWorkflow(WorkflowInterface $workflow, array $listeners): InspectableItem
    {
        $definition = $workflow->getDefinition();
        $metadataStore = $definition->getMetadataStore();
        $name = $workflow->getName();

        $places = [];
        foreach (array_keys($definition->getPlaces()) as $place) {
            $metadata = $metadataStore->getPlaceMetadata((string) $place);
            $places[(string) $place] = $metadata === [] ? null : Normalizer::normalize($metadata);
        }

        $transitions = [];
        foreach ($definition->getTransitions() as $transition) {
            $transitions[$transition->getName()][] = Normalizer::compact([
                'from' => $transition->getFroms(),
                'to' => $transition->getTos(),
                'metadata' => $metadataStore->getTransitionMetadata($transition),
            ]);
        }
        $transitionCount = \count($transitions);
        $transitions = array_map(static fn (array $arcs): array => \count($arcs) === 1 ? $arcs[0] : $arcs, $transitions);

        $ownListeners = $listeners;

        $sections = [
            new DetailSection('States', [
                'initial' => $definition->getInitialPlaces(),
                // Plain list of names unless at least one place carries metadata
                'places' => array_filter($places) === [] ? array_keys($places) : $places,
            ], true, \count($places)),
            new DetailSection('Transitions', $transitions, true, $transitionCount),
            new DetailSection('Callbacks', $ownListeners, false, array_sum(array_map(\count(...), $ownListeners))),
        ];

        $metadata = $metadataStore->getWorkflowMetadata();
        if ($metadata !== []) {
            $sections[] = new DetailSection('Metadata', Normalizer::compact($metadata));
        }

        return new InspectableItem(
            'workflow.' . $name,
            $name,
            // In debug mode workflows are wrapped by TraceableWorkflow, hence the name list
            $workflow instanceof StateMachine || \in_array($name, $this->stateMachineNames, true) ? 'state_machine' : 'workflow',
            $sections,
        );
    }

    /**
     * @param array<array-key, mixed> $graph
     */
    private function describeWinzouGraph(string $name, array $graph): InspectableItem
    {
        $states = \is_array($graph['states'] ?? null) ? array_values($graph['states']) : [];
        $transitions = \is_array($graph['transitions'] ?? null) ? $graph['transitions'] : [];
        $callbacks = \is_array($graph['callbacks'] ?? null) ? array_filter($graph['callbacks']) : [];

        $callbackCount = 0;
        foreach ($callbacks as $group) {
            $callbackCount += \is_array($group) ? \count($group) : 0;
        }

        return new InspectableItem('winzou.' . $name, $name, 'winzou', [
            new DetailSection('States', Normalizer::compact([
                'class' => $graph['class'] ?? null,
                'property_path' => $graph['property_path'] ?? null,
                'places' => $states,
            ]), true, \count($states)),
            new DetailSection('Transitions', Normalizer::compact($transitions), true, \count($transitions)),
            new DetailSection('Callbacks', Normalizer::compact($callbacks), false, $callbackCount),
        ]);
    }

    /**
     * Listeners of the events a workflow dispatches, asked event by event so that
     * only those listeners are instantiated, not every listener of the application.
     *
     * @return array<string, list<string>> listeners indexed by event name
     */
    private function workflowListeners(WorkflowInterface $workflow): array
    {
        if ($this->eventDispatcher === null) {
            return [];
        }

        $definition = $workflow->getDefinition();
        $prefix = 'workflow.' . $workflow->getName() . '.';

        $transitionNames = array_unique(array_map(static fn ($transition): string => $transition->getName(), $definition->getTransitions()));
        $places = array_map(strval(...), array_keys($definition->getPlaces()));

        $events = [];
        foreach (['guard', 'transition', 'completed', 'announce'] as $type) {
            $events[] = $prefix . $type;
            foreach ($transitionNames as $transition) {
                $events[] = $prefix . $type . '.' . $transition;
            }
        }
        foreach (['leave', 'enter', 'entered'] as $type) {
            $events[] = $prefix . $type;
            foreach ($places as $place) {
                $events[] = $prefix . $type . '.' . $place;
            }
        }

        $listeners = [];
        foreach ($events as $event) {
            try {
                if (! $this->eventDispatcher->hasListeners($event)) {
                    continue;
                }
                foreach ($this->eventDispatcher->getListeners($event) as $callable) {
                    $listeners[$event][] = self::describeCallable($callable);
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $listeners;
    }

    private static function describeCallable(mixed $callable): string
    {
        if (\is_array($callable) && isset($callable[0], $callable[1]) && \is_string($callable[1])) {
            $target = $callable[0];
            $class = \is_object($target) ? $target::class : (\is_string($target) ? $target : get_debug_type($target));

            return $class . '::' . $callable[1];
        }

        if ($callable instanceof \Closure) {
            $reflection = new \ReflectionFunction($callable);
            $class = $reflection->getClosureThis() !== null
                ? $reflection->getClosureThis()::class
                : $reflection->getClosureScopeClass()?->name;

            return ($class !== null ? $class . '::' : '') . $reflection->getName();
        }

        if (\is_object($callable)) {
            return $callable::class . '::__invoke';
        }

        return \is_string($callable) ? $callable : get_debug_type($callable);
    }
}
