<?php

namespace App\Jobs\Social;

use App\Services\Social\PinterestPublishingService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PublishPinterestPost implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 600;

    public function __construct(
        public int $targetId
    ) {
        $this->onQueue('social-publishing');

        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'pinterest-target-' . $this->targetId;
    }

    public function handle(
        PinterestPublishingService $service
    ): void {
        $service->publish($this->targetId);
    }
}
