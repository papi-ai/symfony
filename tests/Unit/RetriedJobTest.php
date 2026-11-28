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

use PapiAI\Core\AgentJob;
use PapiAI\Core\Contracts\AgentInterface;
use PapiAI\Core\Exception\AuthenticationException;
use PapiAI\Core\Exception\ProviderException;
use PapiAI\Core\Response;
use PapiAI\Symfony\Queue\JobStatuses;
use PapiAI\Symfony\Queue\RunAgentJob;
use PapiAI\Symfony\Queue\RunAgentJobHandler;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\EventListener\SendFailedMessageForRetryListener;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Retry\MultiplierRetryStrategy;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Worker;

/**
 * Consumes up to $messages messages the way messenger:consume does, with a retry strategy of
 * three retries and no delay.
 *
 * @return array{0: JobStatuses, 1: InMemoryTransport}
 */
function workedThrough(AgentInterface $agent, int $messages): array
{
    $statuses = new JobStatuses(new ArrayAdapter());
    $handler = new RunAgentJobHandler(new ServiceLocator(['app.agent' => fn () => $agent]), $statuses);
    $transport = new InMemoryTransport();
    $dispatcher = new EventDispatcher();
    $dispatcher->addSubscriber(new SendFailedMessageForRetryListener(
        new ServiceLocator(['async' => fn () => $transport]),
        new ServiceLocator(['async' => fn () => new MultiplierRetryStrategy(3, 0)]),
    ));
    $dispatcher->addSubscriber(new StopWorkerOnMessageLimitListener($messages));
    $bus = new MessageBus([new HandleMessageMiddleware(new HandlersLocator([RunAgentJob::class => [$handler]]))]);

    $transport->send(new Envelope(new RunAgentJob('job-1', new AgentJob('app.agent', 'Hi'))));
    (new Worker(['async' => $transport], $bus, $dispatcher))->run();

    return [$statuses, $transport];
}

describe('A queued agent job in a Messenger worker', function () {
    it('is retried after a failure, and completes on the attempt that works', function () {
        $agent = Mockery::mock(AgentInterface::class);
        $agent->expects('run')->andThrow(new ProviderException('Overloaded', 'test', 529));
        $agent->expects('run')->andReturn(new Response(text: 'Lisbon'));

        [$statuses, $transport] = workedThrough($agent, messages: 2);

        expect($statuses->of('job-1')->isCompleted())->toBeTrue();
        expect($statuses->of('job-1')->result?->text)->toBe('Lisbon');
        expect($transport->getSent())->toHaveCount(2);
    });

    it('is not retried when the provider rejects the key', function () {
        $agent = Mockery::mock(AgentInterface::class);
        $agent->expects('run')->once()->andThrow(new AuthenticationException('test'));

        [$statuses, $transport] = workedThrough($agent, messages: 1);

        expect($statuses->of('job-1')->isFailed())->toBeTrue();
        expect($transport->getSent())->toHaveCount(1);
        expect($transport->getRejected())->toHaveCount(1);
    });
});
