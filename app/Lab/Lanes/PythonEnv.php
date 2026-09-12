<?php

declare(strict_types=1);

namespace App\Lab\Lanes;

/**
 * Where the Python lane's interpreter is, decided in ONE place.
 *
 * The lane runs in a venv under `lanes/python/.venv` so installing 23
 * `fancy-<slug>` packages does not write into whatever Python this machine
 * happens to have on PATH. Both the installer and the lane need to agree on
 * which interpreter that is, and two copies of that answer is two places to be
 * wrong — the lab would install into one interpreter and run in another, and the
 * lane would report the packages missing while the install said it had succeeded.
 */
final class PythonEnv
{
    public static function root(): string
    {
        return base_path('lanes/python');
    }

    /** The venv's interpreter, whether or not it exists yet. */
    public static function venvPython(): string
    {
        // Windows puts it in Scripts\python.exe; POSIX in bin/python.
        return PHP_OS_FAMILY === 'Windows'
            ? self::root().'/.venv/Scripts/python.exe'
            : self::root().'/.venv/bin/python';
    }

    public static function hasVenv(): bool
    {
        return is_file(self::venvPython());
    }

    /**
     * The interpreter to use: the venv's when it exists, otherwise the system's.
     *
     * Falling back rather than failing is deliberate — `lab:lanes:setup` has to
     * be able to CREATE the venv, and it needs an interpreter to do it with.
     */
    public static function python(): string
    {
        return self::hasVenv() ? self::venvPython() : self::systemPython();
    }

    /** The first interpreter on PATH that answers, or `python` as the name to report. */
    public static function systemPython(): string
    {
        foreach (['python', 'python3', 'py'] as $candidate) {
            $probe = @shell_exec(escapeshellarg($candidate).' --version 2>&1');
            if (is_string($probe) && preg_match('/^Python 3\./', trim($probe)) === 1) {
                return $candidate;
            }
        }

        return 'python';
    }
}
