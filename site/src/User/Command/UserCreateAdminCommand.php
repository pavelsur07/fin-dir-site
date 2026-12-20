<?php

declare(strict_types=1);

namespace App\User\Command;

use App\User\DTO\UserInput;
use App\User\Exception\UserEmailAlreadyTaken;
use App\User\Service\UserSaver;
use App\User\ValueObject\UserRole;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Первый администратор и восстановление доступа, если войти больше некому. */
#[AsCommand(name: 'app:user:create-admin', description: 'Create an administrator and print a temporary password')]
final class UserCreateAdminCommand extends Command
{
    public function __construct(private readonly UserSaver $saver, private readonly ValidatorInterface $validator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Login')
            ->addArgument('name', InputArgument::REQUIRED, 'Display name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $user = new UserInput();
        $user->email = (string) $input->getArgument('email');
        $user->name = (string) $input->getArgument('name');
        $user->role = UserRole::ADMIN;

        $violations = $this->validator->validate($user);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error((string) $violation->getMessage());
            }

            return Command::INVALID;
        }

        try {
            $issued = $this->saver->create($user);
        } catch (UserEmailAlreadyTaken) {
            $io->error('Пользователь с таким email уже есть.');

            return Command::FAILURE;
        }

        $io->writeln('Администратор создан. При первом входе система попросит сменить пароль.');
        $io->writeln('Временный пароль: '.$issued->password, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
