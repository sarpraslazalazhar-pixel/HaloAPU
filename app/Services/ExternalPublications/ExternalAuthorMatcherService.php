<?php

namespace App\Services\ExternalPublications;

use App\Models\Admin;
use App\Models\ExternalAuthorAlias;
use App\Models\ExternalPublication;

class ExternalAuthorMatcherService
{
    /**
     * Preload explicit aliases and unambiguous admin name/username maps for matching.
     *
     * @return array{
     *     aliases: array<string, int>,
     *     by_name: array<string, int>,
     *     by_username: array<string, int>
     * }
     */
    public function buildLookup(string $source = ExternalPublication::SOURCE_ALAZHARPEDULI): array
    {
        $aliases = ExternalAuthorAlias::query()
            ->where('source', $source)
            ->pluck('admin_id', 'normalized_author_name')
            ->mapWithKeys(fn ($adminId, $norm) => [(string) $norm => (int) $adminId])
            ->all();

        $byName = [];
        $byUsername = [];

        $admins = Admin::query()->get(['id', 'name', 'username']);
        foreach ($admins as $admin) {
            $adminId = (int) $admin->id;
            $rawName = trim((string) ($admin->getRawOriginal('name') ?? ''));
            $normName = ExternalPublication::normalizeAuthorName($rawName);
            if ($normName !== null) {
                $byName[$normName] = array_key_exists($normName, $byName) ? null : $adminId;
            }

            $normUsername = ExternalPublication::normalizeAuthorName((string) ($admin->getRawOriginal('username') ?? $admin->username));
            if ($normUsername !== null) {
                $byUsername[$normUsername] = array_key_exists($normUsername, $byUsername) ? null : $adminId;
            }
        }

        return [
            'aliases' => $aliases,
            'by_name' => array_filter($byName, static fn (?int $id) => $id !== null),
            'by_username' => array_filter($byUsername, static fn (?int $id) => $id !== null),
        ];
    }

    /**
     * Resolve an external author name using priority: explicit alias -> unique Admin name -> unique Admin username.
     *
     * @param  array{aliases: array<string, int>, by_name: array<string, int>, by_username: array<string, int>}  $lookup
     * @return array{
     *     normalized_author_name: string|null,
     *     matched_admin_id: int|null,
     *     match_source: string|null
     * }
     */
    public function resolve(?string $authorName, array $lookup): array
    {
        $normalized = ExternalPublication::normalizeAuthorName($authorName);
        if ($normalized === null) {
            return [
                'normalized_author_name' => null,
                'matched_admin_id' => null,
                'match_source' => null,
            ];
        }

        if (isset($lookup['aliases'][$normalized])) {
            return [
                'normalized_author_name' => $normalized,
                'matched_admin_id' => (int) $lookup['aliases'][$normalized],
                'match_source' => ExternalPublication::MATCH_ALIAS,
            ];
        }

        if (isset($lookup['by_name'][$normalized])) {
            return [
                'normalized_author_name' => $normalized,
                'matched_admin_id' => (int) $lookup['by_name'][$normalized],
                'match_source' => ExternalPublication::MATCH_AUTO_NAME,
            ];
        }

        if (isset($lookup['by_username'][$normalized])) {
            return [
                'normalized_author_name' => $normalized,
                'matched_admin_id' => (int) $lookup['by_username'][$normalized],
                'match_source' => ExternalPublication::MATCH_AUTO_USERNAME,
            ];
        }

        return [
            'normalized_author_name' => $normalized,
            'matched_admin_id' => null,
            'match_source' => null,
        ];
    }

    /**
     * Re-evaluate matching for all stored publications of a given source.
     */
    public function rematchAll(string $source = ExternalPublication::SOURCE_ALAZHARPEDULI): int
    {
        $lookup = $this->buildLookup($source);
        $updated = 0;

        ExternalPublication::query()
            ->where('source', $source)
            ->where(function ($q): void {
                $q->whereNull('match_source')
                    ->orWhere('match_source', '!=', ExternalPublication::MATCH_MANUAL);
            })
            ->orderBy('id')
            ->chunkById(200, function ($publications) use ($lookup, &$updated): void {
                foreach ($publications as $publication) {
                    $resolved = $this->resolve($publication->author_name, $lookup);
                    if ($this->applyMatchIfChanged($publication, $resolved)) {
                        $updated++;
                    }
                }
            });

        return $updated;
    }

    /**
     * Re-evaluate matching for stored publications sharing a specific normalized author name.
     */
    public function rematchAuthor(string $source, string $normalizedAuthorName): int
    {
        $lookup = $this->buildLookup($source);
        $updated = 0;

        $publications = ExternalPublication::query()
            ->where('source', $source)
            ->where('normalized_author_name', $normalizedAuthorName)
            ->where(function ($q): void {
                $q->whereNull('match_source')
                    ->orWhere('match_source', '!=', ExternalPublication::MATCH_MANUAL);
            })
            ->get();

        foreach ($publications as $publication) {
            $resolved = $this->resolve($publication->author_name, $lookup);
            if ($this->applyMatchIfChanged($publication, $resolved)) {
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * @param  array{normalized_author_name: string|null, matched_admin_id: int|null, match_source: string|null}  $resolved
     */
    private function applyMatchIfChanged(ExternalPublication $publication, array $resolved): bool
    {
        if (
            $publication->normalized_author_name === $resolved['normalized_author_name']
            && $publication->matched_admin_id === $resolved['matched_admin_id']
            && $publication->match_source === $resolved['match_source']
        ) {
            return false;
        }

        $publication->update($resolved);

        return true;
    }
}
