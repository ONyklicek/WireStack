<?php

declare(strict_types=1);

namespace NyonCode\WireBoost\Enums;

/**
 * Why `wire-boost:install` writes where it writes.
 */
enum ProjectRootOrigin: string
{
    /** Named with `--path`. */
    case Option = 'option';

    /** A package run under Testbench: the directory the command was started in. */
    case Testbench = 'testbench';

    /** An application: its base path. */
    case Application = 'application';
}
