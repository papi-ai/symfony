<?php

/*
 * This file is part of PapiAI,
 * A simple but powerful PHP library for building AI agents.
 *
 * (c) Marcello Duarte <marcello.duarte@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PapiAI\Symfony;

/**
 * The bundle under the name Symfony Flex derives from the package's namespace.
 *
 * Flex registers a bundle that has no recipe only when it finds a class of this name, so this
 * is the class `composer require papi-ai/symfony` adds to config/bundles.php. It is PapiBundle
 * in every other respect, and an application that registered PapiBundle by hand needs no change.
 */
final class PapiAISymfonyBundle extends PapiBundle
{
}
