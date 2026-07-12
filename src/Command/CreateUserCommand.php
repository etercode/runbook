<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates a user from the CLI. Handy for seeding the first admin / the MCP
 * author. Use --admin to grant ROLE_ADMIN in the same step.
 */
#[AsCommand(name: 'app:user:create', description: 'Create a user (optionally an admin)')]
class CreateUserCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email')
            ->addArgument('password', InputArgument::REQUIRED, 'Password (min 8 chars)')
            ->addOption('username', null, InputOption::VALUE_REQUIRED, 'Username (defaults to the email local part)')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Display name', 'Admin')
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Grant ROLE_ADMIN');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = (string) $input->getArgument('email');
        $password = (string) $input->getArgument('password');
        $username = (string) ($input->getOption('username') ?? '') ?: strstr($email, '@', true) ?: $email;
        $name = (string) $input->getOption('name');

        if (\strlen($password) < 8) {
            $io->error('Password must be at least 8 characters.');

            return Command::FAILURE;
        }
        if ($this->users->existsActiveByEmail($email)) {
            $io->error(sprintf('A user with email "%s" already exists.', $email));

            return Command::FAILURE;
        }
        if ($this->users->existsActiveByUsername($username)) {
            $io->error(sprintf('A user with username "%s" already exists.', $username));

            return Command::FAILURE;
        }

        $user = (new User())
            ->setEmail($email)
            ->setUsername($username)
            ->setName($name)
            ->setRoles($input->getOption('admin') ? ['ROLE_ADMIN'] : []);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        $this->em->persist($user);
        $this->em->flush();

        $io->success(sprintf('Created %s%s (username: %s).', $email, $input->getOption('admin') ? ' [admin]' : '', $username));

        return Command::SUCCESS;
    }
}
