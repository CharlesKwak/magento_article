<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Agent;

class AgentRegistry
{
    /** @var array<string, AgentInterface> */
    private array $agents = [];

    /**
     * @param array<int|string, AgentInterface> $agents Optional extra or override agents via DI.
     */
    public function __construct(array $agents = [])
    {
        foreach ([
            new StrategistAgent(),
            new MerchandiserAgent(),
            new CopywriterAgent(),
            new DesignerAgent(),
        ] as $builtin) {
            $this->agents[$builtin->id()] = $builtin;
        }
        foreach ($agents as $agent) {
            if ($agent instanceof AgentInterface) {
                $this->agents[$agent->id()] = $agent;
            }
        }
    }

    public function get(string $id): AgentInterface
    {
        $key = $this->normalizeId($id);
        if (!isset($this->agents[$key])) {
            throw new \InvalidArgumentException('Unsupported Studio agent.');
        }
        return $this->agents[$key];
    }

    public function has(string $id): bool
    {
        return isset($this->agents[$this->normalizeId($id)]);
    }

    private function normalizeId(string $id): string
    {
        $key = strtolower(trim($id));
        return $key === 'md' ? 'merchandiser' : $key;
    }

    /**
     * @return array<string, AgentInterface>
     */
    public function all(): array
    {
        return $this->agents;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->agents);
    }

    /**
     * @return list<array{id: string, label: string, role: string, stages: list<string>, actions: list<string>}>
     */
    public function metadata(): array
    {
        $list = [];
        foreach ($this->agents as $agent) {
            $list[] = [
                'id' => $agent->id(),
                'label' => $agent->label(),
                'role' => $agent->role(),
                'stages' => $agent->stages(),
                'actions' => $agent->actions(),
            ];
        }
        return $list;
    }
}
