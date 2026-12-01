<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Commands\Concerns;

use Octfx\ScDataDumper\Commands\GenerateCache;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\OutputInterface;

trait GeneratesCache
{
    protected function generateCache(string $scDataPath, OutputInterface $output): int
    {
        $application = $this->getApplication();

        if ($application !== null) {
            $cacheCommand = $application->find('generate:cache');
            $cacheInput = new ArrayInput(['path' => $scDataPath]);
            $cacheInput->setInteractive(false);

            return $cacheCommand->run($cacheInput, $output);
        }

        $cacheCommand = new GenerateCache;
        $cacheInput = new ArrayInput(['path' => $scDataPath]);
        $cacheInput->setInteractive(false);

        return $cacheCommand->run($cacheInput, $output);
    }
}
