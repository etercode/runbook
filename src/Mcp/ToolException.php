<?php

namespace App\Mcp;

/**
 * A recoverable problem executing an MCP tool (bad arguments, missing entity).
 * The message is returned to the model as an error tool result rather than
 * breaking the JSON-RPC stream.
 */
class ToolException extends \RuntimeException
{
}
