<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use NyonCode\WireCore\Core\Plugin\PluginManager;
use NyonCode\WireCore\Foundation\Enums\Hook;

#[Name('describe-hooks')]
#[Description('List the hook listeners registered in the application, in the order a dispatch runs them — priority, `for:` scope, owning plugin, whether it was registered during a request, which dispatcher it belongs to and the callback (`Closure@file:line` or `Class::method`) — plus each hook\'s error policy: `propagate` (a listener that throws fails the dispatch) or `isolate` (it is reported and stepped over). Pass `hook` for one hook; omit it for every hook something listens to, plus the names the framework ships.')]
class DescribeHooks extends BoostTool
{
    public function __construct(private PluginManager $manager) {}

    protected function run(Request $request): Response
    {
        $name = trim((string) $request->get('hook'));

        if ($name !== '') {
            return $this->json([
                'hook' => $name,
                'errorPolicy' => $this->manager->errorPolicy($name)->value,
                'listeners' => $this->manager->listeners($name),
            ]);
        }

        $hooks = [];
        $policies = [];

        foreach ($this->manager->hookNames() as $hook) {
            $hooks[$hook] = $this->manager->listeners($hook);
            $policies[$hook] = $this->manager->errorPolicy($hook)->value;
        }

        return $this->json([
            'hooks' => $hooks,
            // Beside the listings rather than inside them, so the shape each
            // listing has had since this tool shipped stays what it was.
            'errorPolicies' => $policies,
            // An empty `hooks` is a normal answer, and this is what makes it a
            // useful one: the names a listener could have been registered on.
            'shipped' => Hook::values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'hook' => $schema->string()->description('Hook name, e.g. "form.saving" or "table.composing". Omit for every hook with a listener.'),
        ];
    }
}
