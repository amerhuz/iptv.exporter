<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class DockerComposeEnv extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'docker:compose-env {--check : Only report whether docker-compose.yml is up to date}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Regenerate the environment variables in docker-compose.yml from .env.example';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $env_example_path = base_path('.env.example');
        $compose_path = base_path('docker-compose.yml');

        if (! file_exists($env_example_path)) {
            $this->error('.env.example not found.');

            return self::FAILURE;
        }

        if (! file_exists($compose_path)) {
            $this->error('docker-compose.yml not found.');

            return self::FAILURE;
        }

        $variables = $this->parseEnvFile(file_get_contents($env_example_path));
        $compose = file_get_contents($compose_path);

        $blocks = [
            'env' => fn (string $indent) => $this->buildEnvironment($variables, $indent),
            'envs' => fn (string $indent) => $this->buildCasaosEnvs($variables, $indent),
        ];

        $updated_compose = $compose;

        foreach ($blocks as $block_name => $builder) {
            $pattern = '/^([ \t]*)# >>> generated:'.$block_name.'\b[^\n]*\n.*?^[ \t]*# <<< generated:'.$block_name.'\b[^\n]*$/ms';

            if (! preg_match($pattern, $updated_compose)) {
                $this->error("Marker block 'generated:{$block_name}' not found in docker-compose.yml.");

                return self::FAILURE;
            }

            $updated_compose = preg_replace_callback($pattern, function ($matches) use ($block_name, $builder) {
                $indent = $matches[1];

                return $indent.'# >>> generated:'.$block_name.' (php artisan docker:compose-env) - do not edit'."\n"
                    .$builder($indent)
                    .$indent.'# <<< generated:'.$block_name;
            }, $updated_compose);
        }

        if ($this->option('check')) {
            if ($updated_compose !== $compose) {
                $this->error('docker-compose.yml is out of date, run: php artisan docker:compose-env');

                return self::FAILURE;
            }

            $this->info('docker-compose.yml is up to date.');

            return self::SUCCESS;
        }

        if ($updated_compose === $compose) {
            $this->info('docker-compose.yml is already up to date ('.count($variables).' variables).');

            return self::SUCCESS;
        }

        file_put_contents($compose_path, $updated_compose);
        $this->info('docker-compose.yml updated with '.count($variables).' variables.');

        return self::SUCCESS;
    }

    /**
     * Parse KEY=VALUE lines. The comment line directly above a key is its description.
     *
     * @return array<int, array{key: string, value: string, description: string}>
     */
    private function parseEnvFile(string $contents): array
    {
        $variables = [];
        $last_comment = '';

        foreach (preg_split('/\R/', $contents) as $line) {
            $line = trim($line);

            if ($line === '') {
                $last_comment = '';

                continue;
            }

            if (str_starts_with($line, '#')) {
                $last_comment = trim(ltrim($line, '#'));

                continue;
            }

            if (! preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $matches)) {
                continue;
            }

            $value = $matches[2];

            if (preg_match('/^"(.*)"$/', $value, $quoted) || preg_match("/^'(.*)'$/", $value, $quoted)) {
                $value = $quoted[1];
            }

            $variables[] = [
                'key' => $matches[1],
                'value' => $value,
                'description' => $last_comment !== '' ? $last_comment : $matches[1],
            ];

            $last_comment = '';
        }

        return $variables;
    }

    private function buildEnvironment(array $variables, string $indent): string
    {
        $yaml = '';

        foreach ($variables as $variable) {
            // "$" must be doubled or docker compose treats it as interpolation.
            $value = str_replace('$', '$$', $variable['value']);
            $yaml .= $indent.$variable['key'].': '.$this->quote($value)."\n";
        }

        return $yaml;
    }

    private function buildCasaosEnvs(array $variables, string $indent): string
    {
        $yaml = '';

        foreach ($variables as $variable) {
            $yaml .= $indent.'- container: '.$variable['key']."\n";
            $yaml .= $indent.'  description:'."\n";
            $yaml .= $indent.'    en_us: '.$this->quote($variable['description'])."\n";
        }

        return $yaml;
    }

    private function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }
}
