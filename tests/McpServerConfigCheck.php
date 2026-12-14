<?php

// The workspace MCP server's name and instructions: by default the app's name and the areas of its enabled tools, the host's from kit.mcp.server.name and
// .instructions; read back from the server context and from initialize and tools/list answers over an in-memory transport. No HTTP.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\Mcp\WorkspaceServer;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function mcpServerCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

try {
    $root = sys_get_temp_dir().'/kit-mcp-server-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));
    $app = Application::configure($root)->withExceptions(fn ($e) => null)->withProviders([FeaturesServiceProvider::class])->create();
    $app->make(Kernel::class)->bootstrap();

    $context = function (): Laravel\Mcp\Server\ServerContext {
        $server = new WorkspaceServer(new FakeTransporter);
        (new ReflectionMethod($server, 'boot'))->invoke($server);

        return $server->createContext();
    };

    config(['app.name' => 'Acme Rota']);
    $default = $context();
    mcpServerCheck($default->implementation->name === 'Acme Rota' && $default->instructions === 'Tools for Acme Rota. Use them for any question about Acme Rota. Writes require the current version and a stable intent key.', 'by default the server is named for the app, and its instructions say what the app is (no tools: no areas)');
    mcpServerCheck(config('kit.mcp.server') === ['name' => null, 'instructions' => null, 'page_size' => 50], 'the config keys exist: name and instructions unset, page_size 50');

    config(['kit.mcp.server.name' => 'Acme workspace', 'kit.mcp.server.instructions' => 'Manage Acme decks and their slides.']);
    $named = $context();
    mcpServerCheck($named->implementation->name === 'Acme workspace' && $named->instructions === 'Manage Acme decks and their slides.', 'the host names the server and words its instructions');

    config(['kit.mcp.server.name' => '  ', 'kit.mcp.server.instructions' => null]);
    $blank = $context();
    mcpServerCheck($blank->implementation->name === 'Acme Rota' && str_starts_with($blank->instructions, 'Tools for Acme Rota.'), 'a blank or null value keeps the default');
    config(['app.name' => '']);
    mcpServerCheck($context()->implementation->name === 'Workspace operations', 'with no app name either, the server keeps the kit\'s name');
    config(['app.name' => 'Acme Rota']);

    // One page holds every tool by default: thirty registered tools come back in one tools/list answer, with no cursor to follow.
    config(['kit.mcp.server.name' => null, 'kit.mcp.server.instructions' => null]);
    $tools = [];
    for ($i = 1; $i <= 30; $i++) {
        $class = 'KitPageTool'.$i;
        eval('final class '.$class.' extends Laravel\\Mcp\\Server\\Tool { protected string $name = "page_tool_'.$i.'"; protected string $description = "Tool '.$i.'"; public function schema(Illuminate\\Contracts\\JsonSchema\\JsonSchema $schema): array { return []; } public function handle(Laravel\\Mcp\\Request $request): Laravel\\Mcp\\Response { return Laravel\\Mcp\\Response::text("ok"); } }');
        $tools[] = $class;
    }
    // This minimal app adopts no feature, so nothing binds the Registry: hold one instance, as a host's FeaturesServiceProvider does.
    $app->instance(Registry::class, $registry = $app->make(Registry::class));
    $registry->tools($tools);
    $list = fn (Laravel\Mcp\Server\ServerContext $context): array => (new Laravel\Mcp\Server\Methods\ListTools)->handle(new Laravel\Mcp\Transport\JsonRpcRequest(1, 'tools/list', []), $context)->toArray()['result'];
    $page = $list($context());
    mcpServerCheck(count($page["tools"]) >= 30 && ! isset($page['nextCursor']) && in_array('page_tool_30', array_column($page['tools'], 'name'), true), 'by default tools/list returns all thirty tools in one page, with no nextCursor');
    config(['kit.mcp.server.page_size' => 10]);
    $page = $list($context());
    mcpServerCheck(count($page['tools']) === 10 && isset($page['nextCursor']), 'a host\'s page_size of 10 pages the list, with a cursor to follow');
    config(['kit.mcp.server.page_size' => 500]);
    mcpServerCheck($context()->perPage() === 50, 'a page_size above laravel/mcp\'s maximum is clamped to it (50)');
    config(['kit.mcp.server.page_size' => 'lots']);
    mcpServerCheck($context()->perPage() === 50, 'a page_size that is not a number falls back to 50');
    config(['kit.mcp.server.page_size' => 0]);
    mcpServerCheck($context()->perPage() === 1, 'a page_size below one is one');
    config(['kit.mcp.server.page_size' => 50]);

    // Over the protocol: initialize names the app and the areas its enabled tools cover (a tool's #[Capability], else its ABILITY's capability, as its last
    // segment in words); a tool without either adds none. Turning a tool off (kit.mcp.tools) drops it from tools/list and its area from the instructions.
    eval('#[Tey\\Kit\\Features\\Mcp\\Capability("workspace.schedule")] final class KitScheduleTool extends Laravel\\Mcp\\Server\\Tool { protected string $name = "schedule_read"; protected string $description = "Read the schedule"; public function schema(Illuminate\\Contracts\\JsonSchema\\JsonSchema $schema): array { return []; } public function handle(Laravel\\Mcp\\Request $request): Laravel\\Mcp\\Response { return Laravel\\Mcp\\Response::text("ok"); } }');
    eval('final class KitTimeOffTool extends Laravel\\Mcp\\Server\\Tool { public const ABILITY = "time_off.read"; protected string $name = "time_off_list"; protected string $description = "List time off"; public function schema(Illuminate\\Contracts\\JsonSchema\\JsonSchema $schema): array { return []; } public function handle(Laravel\\Mcp\\Request $request): Laravel\\Mcp\\Response { return Laravel\\Mcp\\Response::text("ok"); } }');
    $registry->abilities(['time_off.read' => 'rota.time_off'])->tools(['KitScheduleTool', 'KitTimeOffTool']);
    $exchange = function (string $method): array {
        $transport = new class implements Laravel\Mcp\Server\Contracts\Transport
        {
            public array $sent = [];

            public function onReceive(Closure $handler): void {}

            public function send(string $message): void
            {
                $this->sent[] = json_decode($message, true);
            }

            public function run(): never
            {
                throw new LogicException('in memory');
            }

            public function stream(Closure $stream): void
            {
                $stream();
            }
        };
        $server = new WorkspaceServer($transport);
        $server->start();
        $server->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $method === 'initialize' ? ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'check', 'version' => '1']] : []]));

        return end($transport->sent)['result'] ?? throw new RuntimeException($method.' answered '.json_encode(end($transport->sent)));
    };
    $initialize = $exchange('initialize');
    mcpServerCheck($initialize['serverInfo']['name'] === 'Acme Rota' && $initialize['instructions'] === 'Tools for Acme Rota, covering its schedule and time off. Use them for any question about Acme Rota. Writes require the current version and a stable intent key.', 'initialize: the server is the app, and its instructions name the areas of the enabled tools ('.$initialize['instructions'].')');
    $names = array_column($exchange('tools/list')['tools'], 'name');
    mcpServerCheck(in_array('schedule_read', $names, true) && in_array('time_off_list', $names, true), 'tools/list lists the tools those areas come from');
    config(['kit.mcp.tools' => ['schedule_read' => false]]);
    $initialize = $exchange('initialize');
    mcpServerCheck($initialize['instructions'] === 'Tools for Acme Rota, covering its time off. Use them for any question about Acme Rota. Writes require the current version and a stable intent key.' && ! in_array('schedule_read', array_column($exchange('tools/list')['tools'], 'name'), true), 'a tool turned off leaves tools/list and takes its area out of the default instructions');
    config(['kit.mcp.tools' => [], 'kit.mcp.server.name' => 'Rota', 'kit.mcp.server.instructions' => 'Shifts and leave for Acme staff.']);
    $initialize = $exchange('initialize');
    mcpServerCheck($initialize['serverInfo']['name'] === 'Rota' && $initialize['instructions'] === 'Shifts and leave for Acme staff.', 'initialize: an app\'s own name and instructions win over the defaults');
    mcpServerCheck(WorkspaceServer::hasOwnInstructions(), 'the app\'s own instructions count as set (kit:preflight then gives no advisory)');
    config(['kit.mcp.server.name' => null, 'kit.mcp.server.instructions' => null]);
    mcpServerCheck(! WorkspaceServer::hasOwnInstructions(), 'unset instructions are not the app\'s own (kit:preflight advises)');

    // The "add an AI assistant" cards: Amp sits beside the others by default, and its card is the command that keeps the address on ampcode.com for every Amp client.
    $cards = fn (): array => Tey\Kit\Features\Mcp\AssistantClients::for('https://kit.test/mcp', 'Acme Studio');
    mcpServerCheck(array_column($cards(), 'key') === ['claude-ai', 'chatgpt', 'claude-code', 'amp', 'cursor', 'vscode'], 'the default cards are Claude, ChatGPT, Claude Code, Amp, Cursor and VS Code, in that order');
    $amp = array_values(array_filter($cards(), fn ($card) => $card->key === 'amp'))[0];
    mcpServerCheck($amp->label === 'Amp' && $amp->install === null && $amp->command === 'amp mcp remote --personal add acme-studio https://kit.test/mcp' && count($amp->steps) === 3 && str_contains($amp->steps[1], 'amp mcp remote --personal login acme-studio'), 'the Amp card is a command to copy: a personal remote definition named by the workspace\'s slug, then sign in');
    config(['kit.mcp.assistants' => ['amp', 'claude-code']]);
    mcpServerCheck(array_column($cards(), 'key') === ['amp', 'claude-code'], 'an app\'s kit.mcp.assistants picks and orders the cards, Amp included');

    echo "MCP server config checks: the server context and an in-memory transport; no HTTP.\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
