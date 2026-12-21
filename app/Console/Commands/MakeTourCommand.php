<?php

namespace App\Console\Commands;

use App\Tours\RegisteredTours;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function Laravel\Prompts\select;

#[AsCommand(name: 'make:tour')]
#[Description('Create a new in-app tour class under a documented role audience')]
class MakeTourCommand extends GeneratorCommand
{
    protected $name = 'make:tour';

    protected $type = 'Tour';

    /**
     * Glossary tour audiences → namespace folder under App\Tours.
     * Ordered by how roles nest in practice (account → membership →
     * booking/task scopes → elevated account powers), not glossary section
     * order or A–Z.
     *
     * @var array<string, string>
     */
    private const array ROLES = [
        'User' => 'User',
        'Member' => 'Member',
        'Attendee' => 'Attendee',
        'Lead instructor' => 'LeadInstructor',
        'Assignee' => 'Assignee',
        'Manager' => 'Manager',
        'Oversight' => 'Oversight',
        'System admin' => 'SystemAdmin',
    ];

    protected function getStub(): string
    {
        return $this->laravel->basePath('stubs/tour.stub');
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        $role = $this->roleFolder();

        return $rootNamespace.'\\Tours\\'.$role;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getArguments(): array
    {
        return [
            ['name', InputArgument::REQUIRED, 'The tour class stem (e.g. PassKey or PassKeyTour)'],
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['role', null, InputOption::VALUE_REQUIRED, 'Audience role folder (User, Oversight, SystemAdmin, Member, Manager, Attendee, LeadInstructor, Assignee)'],
            ['force', 'f', InputOption::VALUE_NONE, 'Create the class even if the tour already exists'],
        ];
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        parent::interact($input, $output);

        if (filled($input->getOption('role'))) {
            return;
        }

        if (! $input->isInteractive()) {
            return;
        }

        $chosen = select(
            label: 'Who is this tour for?',
            options: array_keys(self::ROLES),
        );

        $input->setOption('role', self::ROLES[$chosen]);
    }

    public function handle()
    {
        if (! filled($this->option('role'))) {
            $this->components->error('The --role option is required when running non-interactively.');

            return static::FAILURE;
        }

        try {
            $this->roleFolder();
        } catch (\InvalidArgumentException $invalidArgumentException) {
            $this->components->error($invalidArgumentException->getMessage());

            return static::FAILURE;
        }

        $result = parent::handle();

        if ($result !== false) {
            $this->components->info('Register the tour in '.RegisteredTours::class.'::all().');
        }

        return $result;
    }

    protected function getNameInput(): string
    {
        $name = trim(str_replace(['/', '\\'], '', parent::getNameInput()));

        if (! str_ends_with($name, 'Tour')) {
            $name .= 'Tour';
        }

        return $name;
    }

    protected function replaceClass($stub, $name)
    {
        $stub = parent::replaceClass($stub, $name);

        return str_replace(['{{ key }}', '{{key}}'], $this->guessKey($name), $stub);
    }

    protected function guessKey(string $qualifiedClass): string
    {
        $relative = str_replace($this->getDefaultNamespace(trim($this->rootNamespace(), '\\')).'\\', '', $qualifiedClass);
        $relative = preg_replace('/Tour$/', '', $relative) ?? $relative;

        $feature = Str::kebab($relative);
        $role = Str::kebab($this->roleFolder());

        return $role.'.'.$feature;
    }

    private function roleFolder(): string
    {
        $role = (string) $this->option('role');
        $normalized = match (Str::lower(str_replace([' ', '_', '-'], '', $role))) {
            'user' => 'User',
            'oversight' => 'Oversight',
            'systemadmin', 'admin' => 'SystemAdmin',
            'member' => 'Member',
            'manager' => 'Manager',
            'attendee' => 'Attendee',
            'leadinstructor', 'lead' => 'LeadInstructor',
            'assignee' => 'Assignee',
            default => null,
        };

        if ($normalized === null) {
            throw new \InvalidArgumentException(
                'Unknown tour role ['.$role.']. Use User, Oversight, SystemAdmin, Member, Manager, Attendee, LeadInstructor, or Assignee.',
            );
        }

        return $normalized;
    }
}
