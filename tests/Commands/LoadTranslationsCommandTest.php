<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\GenerateCache;
use Octfx\ScDataDumper\Commands\LoadData;
use Octfx\ScDataDumper\Commands\LoadTranslations;
use Octfx\ScDataDumper\Services\LocalizationService;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

final class LoadTranslationsCommandTest extends ScDataTestCase
{
    public function test_bom_is_only_removed_at_file_start(): void
    {
        $bom = "\xEF\xBB\xBF";
        $contents = "2019_Ann_Sale_Day1=Expo-hall Day 01\nlater=inside{$bom}value\n{$bom}key=retained\nfallback,P=Fallback\nexact=Exact\nexact,P=Other\n";

        $this->writeFile('Data/Localization/french/global.ini', 'fallback=Français');

        $exports = [];

        foreach (['', $bom] as $prefix) {
            $this->writeFile('Data/Localization/english/global.ini', $prefix.$contents);

            $service = new LocalizationService($this->tempDir);

            self::assertSame('Expo-hall Day 01', $service->getTranslation('2019_Ann_Sale_Day1'));
            self::assertSame('Fallback', $service->getTranslation('fallback'));
            self::assertSame('Exact', $service->getTranslation('exact'));
            self::assertSame('missing', $service->getTranslation('missing'));
            self::assertSame('Français', $service->getTranslation('fallback', 'french'));

            $tester = new CommandTester(new LoadTranslations);

            self::assertSame(0, $tester->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir.'/output']));

            $exports[] = $this->readJsonFile('output/labels.json');
        }

        self::assertSame($exports[0], $exports[1]);
        self::assertArrayNotHasKey($bom.'2019_Ann_Sale_Day1', $exports[1]);
        self::assertSame('Expo-hall Day 01', $exports[1]['2019_Ann_Sale_Day1']);
        self::assertSame('inside'.$bom.'value', $exports[1]['later']);
        self::assertSame('retained', $exports[1][$bom.'key']);
    }

    public function test_creates_nested_destination(): void
    {
        $this->writeFile('Data/Localization/english/global.ini', 'greeting=Hello');

        $tester = new CommandTester(new LoadTranslations);
        $result = $tester->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir.'/new/nested']);

        self::assertSame(0, $result);
        self::assertSame(['greeting' => 'Hello'], $this->readJsonFile('new/nested/labels.json'));
    }

    public function test_replaces_existing_labels(): void
    {
        $this->writeFile('Data/Localization/english/global.ini', 'greeting=Hello');
        $this->writeFile('output/labels.json', '{"old":"value"}');

        $tester = new CommandTester(new LoadTranslations);

        self::assertSame(0, $tester->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir.'/output']));
        self::assertSame(['greeting' => 'Hello'], $this->readJsonFile('output/labels.json'));
    }

    public function test_blocked_destination_fails(): void
    {
        $this->writeFile('Data/Localization/english/global.ini', 'greeting=Hello');
        $this->writeFile('blocked', 'file');

        $tester = new CommandTester(new LoadTranslations);

        self::assertNotSame(0, $tester->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir.'/blocked/nested']));
        self::assertFileDoesNotExist($this->tempDir.'/blocked/nested/labels.json');
    }

    public function test_load_data_reaches_tags_only_after_writing_labels(): void
    {
        $this->writeFile('Data/Localization/english/global.ini', 'greeting=Hello');
        $this->writeCacheFiles();
        $this->writeFile('socpak_mappings.json', '{}');

        $tags = new class extends Command
        {
            public array $labelsExistAtCalls = [];

            protected function configure(): void
            {
                $this->setName('load:tags');
                $this->addArgument('scDataPath', InputArgument::REQUIRED);
                $this->addArgument('jsonOutPath', InputArgument::REQUIRED);
                $this->addOption('overwrite', null, InputOption::VALUE_NONE);
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $this->labelsExistAtCalls[] = is_file($input->getArgument('jsonOutPath').'/labels.json');

                return Command::FAILURE;
            }
        };
        $application = new Application;

        $application->addCommand(new GenerateCache);
        $application->addCommand(new LoadTranslations);
        $application->addCommand($tags);

        $loadData = new LoadData;

        $application->addCommand($loadData);

        $tester = new CommandTester($loadData);

        self::assertSame(1, $tester->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir.'/new/nested']));
        self::assertSame([true], $tags->labelsExistAtCalls);
        self::assertSame(['greeting' => 'Hello'], $this->readJsonFile('new/nested/labels.json'));

        $tags->labelsExistAtCalls = [];

        $this->writeFile('blocked', 'file');
        self::assertNotSame(0, $tester->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir.'/blocked/nested']));
        self::assertSame([], $tags->labelsExistAtCalls);
        self::assertFileDoesNotExist($this->tempDir.'/blocked/nested/labels.json');
    }
}
