<?

declare(strict_types=1);

namespace Beeralex\Apiship;

function log(string $message, int $traceDepth = 6, bool $showArgs = false): void
{
    $options = service(Options::class);
    if ($options->logsEnable) {
        \AddMessage2Log($message, $options->getModuleId(), $traceDepth, $showArgs);
    }
}
