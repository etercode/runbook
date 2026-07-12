<?php

namespace App\Command;

use App\Mcp\ToolRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The Runbook MCP server. Speaks the Model Context Protocol over stdio as
 * newline-delimited JSON-RPC 2.0, so an MCP client (Claude Desktop / Claude
 * Code) can let the AI write and repair content in the app. It reuses the same
 * domain services as the HTTP API via {@see ToolRegistry}.
 *
 * Wire it into an MCP client with a stdio command like:
 *   docker compose exec -T php php bin/console app:mcp
 *
 * Protocol notes: stdout carries ONLY JSON-RPC messages (one per line); all
 * human-readable logging goes to stderr.
 */
#[AsCommand(name: 'app:mcp', description: 'Run the Runbook MCP server (JSON-RPC over stdio)')]
class McpServerCommand extends Command
{
    private const PROTOCOL_VERSION = '2024-11-05';

    public function __construct(
        private readonly ToolRegistry $tools,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // A server that never times out; only stderr is used for logging.
        set_time_limit(0);
        $stderr = $output instanceof \Symfony\Component\Console\Output\ConsoleOutputInterface
            ? $output->getErrorOutput()
            : $output;
        $stderr->writeln('<info>Runbook MCP server ready (stdio).</info>');

        $stdin = fopen('php://stdin', 'rb');
        $stdout = fopen('php://stdout', 'wb');
        if (false === $stdin || false === $stdout) {
            $stderr->writeln('<error>Could not open stdio streams.</error>');

            return Command::FAILURE;
        }

        while (false !== ($line = fgets($stdin))) {
            $line = trim($line);
            if ('' === $line) {
                continue;
            }

            $response = $this->handleLine($line);
            // Notifications produce no response.
            if (null !== $response) {
                fwrite($stdout, json_encode($response, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)."\n");
                fflush($stdout);
            }
        }

        return Command::SUCCESS;
    }

    /**
     * Parse one JSON-RPC line and produce a response array, or null for a
     * notification (a message with no id).
     *
     * @return array<string, mixed>|null
     */
    private function handleLine(string $line): ?array
    {
        try {
            $message = json_decode($line, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->error(null, -32700, 'Parse error');
        }

        if (!\is_array($message) || !isset($message['method'])) {
            return $this->error($message['id'] ?? null, -32600, 'Invalid Request');
        }

        $id = $message['id'] ?? null;
        $method = (string) $message['method'];
        /** @var array<string, mixed> $params */
        $params = \is_array($message['params'] ?? null) ? $message['params'] : [];

        // Notifications (no id) are acknowledged silently.
        if (null === $id) {
            return null;
        }

        return match ($method) {
            'initialize' => $this->result($id, $this->handleInitialize($params)),
            'tools/list' => $this->result($id, ['tools' => $this->tools->definitions()]),
            'tools/call' => $this->result($id, $this->callTool($params)),
            'ping' => $this->result($id, new \stdClass()),
            default => $this->error($id, -32601, sprintf('Method not found: %s', $method)),
        };
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function handleInitialize(array $params): array
    {
        $clientVersion = \is_string($params['protocolVersion'] ?? null) ? $params['protocolVersion'] : self::PROTOCOL_VERSION;

        return [
            'protocolVersion' => $clientVersion,
            'capabilities' => ['tools' => new \stdClass()],
            'serverInfo' => ['name' => 'runbook', 'version' => '0.1.0'],
            'instructions' => 'Runbook stores step-by-step learning notes. Use list_posts/get_post to read, create_post/add_step to save new instructions, and update_post/update_step to fix earlier mistakes.',
        ];
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function callTool(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        /** @var array<string, mixed> $arguments */
        $arguments = \is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        return $this->tools->call($name, $arguments);
    }

    /**
     * @param array<string, mixed>|\stdClass $result
     *
     * @return array<string, mixed>
     */
    private function result(mixed $id, array|\stdClass $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
