<?php

namespace App\Support;

class BannerRenderScope
{
    public const SHARED = 'shared';

    public const CLIENT = 'client';

    /**
     * Variables whose values do not depend on the client requesting a banner.
     *
     * @var array<int, string>
     */
    private const SHARED_VARIABLE_PREFIXES = [
        'CURRENT_',
        'VIRTUALSERVER_',
        'CONNECTION_',
        'SERVERGROUP_',
        'TWITCH_',
    ];

    /**
     * Return the prefixes also used by the browser-side scope preview.
     *
     * @return array<int, string>
     */
    public static function sharedVariablePrefixes(): array
    {
        return self::SHARED_VARIABLE_PREFIXES;
    }

    /**
     * Analyze all text configurations belonging to a banner template.
     *
     * Unknown variables are treated as client-specific so that a new variable
     * cannot accidentally make a cached image visible to the wrong client.
     *
     * @param  iterable<int, mixed>  $texts
     * @return array{scope: string, variables: array<int, string>, has_variables: bool}
     */
    public function analyze(iterable $texts): array
    {
        $variables = [];

        foreach ($texts as $text) {
            if (! is_string($text)) {
                continue;
            }

            preg_match_all('/%([A-Z0-9_?]+)%/i', $text, $matches);

            foreach ($matches[1] ?? [] as $variable) {
                $variables[strtoupper($variable)] = true;
            }
        }

        $variables = array_keys($variables);
        sort($variables, SORT_STRING);

        $scope = self::SHARED;
        foreach ($variables as $variable) {
            if (! $this->isSharedVariable($variable)) {
                $scope = self::CLIENT;
                break;
            }
        }

        return [
            'scope' => $scope,
            'variables' => $variables,
            'has_variables' => $variables !== [],
        ];
    }

    /**
     * Determine the scope without exposing the analysis details.
     *
     * @param  iterable<int, mixed>  $texts
     */
    public function determine(iterable $texts): string
    {
        return $this->analyze($texts)['scope'];
    }

    private function isSharedVariable(string $variable): bool
    {
        foreach (self::SHARED_VARIABLE_PREFIXES as $prefix) {
            if (str_starts_with($variable, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
