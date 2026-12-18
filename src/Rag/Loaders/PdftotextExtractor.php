<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Rag\Loaders;

use Juksgraphic\ChatBot\Contracts\PdfExtractorInterface;
use Juksgraphic\ChatBot\Exceptions\DocumentLoadException;

/**
 * Reads PDF text with the pdftotext program.
 *
 * Fast and accurate. Install poppler-utils
 * (apt) or poppler (brew) on the server.
 */
final readonly class PdftotextExtractor implements PdfExtractorInterface
{
    /**
     * Create the extractor.
     *
     * @param  string  $binary  Program name or full path.
     */
    public function __construct(
        /** Program name or full path. */
        public string $binary = 'pdftotext',
    ) {}

    /**
     * Tell if the program can be run.
     *
     * @param  string  $binary  Program name or full path.
     * @return bool
     */
    public static function isAvailable(string $binary = 'pdftotext'): bool
    {
        [$code] = self::run([$binary, '-v']);

        return $code === 0;
    }

    /**
     * Run pdftotext and get its output.
     *
     * @param  string  $path  PDF file path.
     * @return string Pages split by a blank line.
     *
     * @throws DocumentLoadException When the program fails.
     */
    public function extract(string $path): string
    {
        // Array command: no shell, no injection
        [$code, $output, $errors] = self::run([$this->binary, '-enc', 'UTF-8', '-q', $path, '-']);

        if ($code !== 0) {
            throw DocumentLoadException::pdfFailed($path, trim($errors) ?: "{$this->binary} exited with code {$code}");
        }

        // Pages end with a form feed
        return str_replace("\f", "\n\n", $output);
    }

    /**
     * Run a command without a shell.
     *
     * @param  list<string>  $command  Program and arguments.
     * @return array{0: int, 1: string, 2: string} Exit code, output, errors.
     */
    private static function run(array $command): array
    {
        if (! self::exists($command[0])) {
            return [-1, '', "cannot find {$command[0]}"];
        }

        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (! is_resource($process)) {
            return [-1, '', 'cannot start '.$command[0]];
        }

        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output, $errors];
    }

    /**
     * Tell if a program can be found.
     *
     * @param  string  $binary  Program name or path.
     * @return bool
     */
    private static function exists(string $binary): bool
    {
        if (str_contains($binary, '/') || str_contains($binary, '\\')) {
            return is_file($binary) && is_executable($binary);
        }

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $folder) {
            if ($folder !== '' && is_executable($folder.DIRECTORY_SEPARATOR.$binary)) {
                return true;
            }
        }

        return false;
    }
}
