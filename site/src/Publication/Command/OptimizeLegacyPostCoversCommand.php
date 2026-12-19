<?php

declare(strict_types=1);

namespace App\Publication\Command;

use App\Publication\Service\LegacyPostCoverOptimizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:post:optimize-legacy-covers', description: 'Готовит адаптивные обложки из прежних PNG с сохранением исходных URL')]
final class OptimizeLegacyPostCoversCommand extends Command
{
    public function __construct(private readonly LegacyPostCoverOptimizer $optimizer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Переключить статьи на подготовленные обложки');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $apply = (bool) $input->getOption('apply');
        $report = $this->optimizer->optimize($apply);
        foreach ($report as $item) {
            $output->writeln(\sprintf('Статья %d: %s → %s', $item['id'], $item['previous'], $item['current'] ?? 'ожидает обработки'));
        }
        $output->writeln(\sprintf('%s: %d.', $apply ? 'Оптимизировано обложек' : 'Найдено PNG-обложек', count($report)));

        return Command::SUCCESS;
    }
}
