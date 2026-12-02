<?php

namespace App\Console\Commands;

use Illuminate\Console\GeneratorCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'make:tour')]
class MakeTourCommand extends GeneratorCommand
{
    protected $name = 'make:tour';

    protected $description = 'Create a new in-app tour class';

    protected $type = 'Tour';

    protected function getStub(): string
    {
        return $this->laravel->basePath('stubs/tour.stub');
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\Tours';
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getArguments(): array
    {
        return [
            ['name', InputArgument::REQUIRED, 'The name of the tour class (e.g. Member/DashboardTour)'],
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['force', 'f', InputOption::VALUE_NONE, 'Create the class even if the tour already exists'],
        ];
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

        return strtolower(str_replace('\\', '.', $relative));
    }

    public function handle()
    {
        $result = parent::handle();

        if ($result !== false) {
            $this->components->info('Register the tour on the panel plugin with ->tours([…::class]).');
        }

        return $result;
    }
}
