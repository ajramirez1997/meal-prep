<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Laravel\Prompts\progress;

/**
 * Downloads freely licensed dish photos from Wikimedia Commons for the demo
 * seeder and records a credits file. Re-runnable: existing photos are kept
 * unless --force is passed.
 */
class FetchDemoPhotosCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:fetch-demo-photos
                            {--force : Re-download photos even if they already exist}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Download freely licensed demo dish photos from Wikimedia Commons and write a credits file';

    private const USER_AGENT = 'MealPrepDemoSeeder/1.0 (local development; contact via project repo)';

    /**
     * Words that indicate an image is not a food photo.
     *
     * @var list<string>
     */
    private const TITLE_BLACKLIST = ['logo', 'icon', 'diagram', 'chart', 'flag', 'coat of arms', 'stamp', 'label', 'book cover', 'poster', 'banknote'];

    /**
     * Licenses acceptable for commercial use in a client demo.
     *
     * @var list<string>
     */
    private const ACCEPTED_LICENSES = ['cc0', 'public domain', 'cc by', 'cc by-sa', 'cc by 2.0', 'cc by 3.0', 'cc by 4.0', 'cc by-sa 3.0', 'cc by-sa 4.0', 'pd'];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $catalogue = require database_path('data/demo-dishes.php');

        /** @var array<string, array<string, mixed>> $dishes */
        $dishes = $catalogue['dishes'];

        $creditsFile = 'dishes/credits.json';
        $credits = Storage::disk('public')->exists($creditsFile) && ! $this->option('force')
            ? json_decode(Storage::disk('public')->get($creditsFile), true) ?? []
            : [];

        $failed = [];

        progress(
            label: 'Downloading dish photos',
            steps: $dishes,
            callback: function (array $dish, $bar) use (&$credits, &$failed): void {
                $slug = Str::slug($dish['name']);
                $path = "dishes/{$slug}.jpg";

                if (Storage::disk('public')->exists($path) && ! $this->option('force')) {
                    $bar->hint("kept {$slug}");

                    return;
                }

                $candidate = $this->findInCuratedPool($slug)
                    ?? $this->findBestImage($dish['photo_search'], $dish['name'])
                    // Fallback: the plain dish name without descriptive extras.
                    ?? $this->findBestImage($this->fallbackSearchTerm($dish['name'], $dish['photo_search']), $dish['name']);

                if ($candidate === null) {
                    $failed[] = $slug;
                    $credits[$slug] = null;
                    $bar->hint("no match for {$slug}");

                    return;
                }

                if (! $this->download($candidate['thumb'], $path)) {
                    $failed[] = $slug;
                    $credits[$slug] = null;
                    $bar->hint("download failed for {$slug}");

                    return;
                }

                $credits[$slug] = [
                    'file' => $candidate['title'],
                    'source' => $candidate['page'],
                    'license' => $candidate['license'],
                    'artist' => $candidate['artist'],
                    'fetched_at' => now()->toIso8601String(),
                ];
                $bar->hint("saved {$slug}");
            },
        );

        $encodedCredits = json_encode($credits, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encodedCredits === false) {
            $this->warn('Could not encode the photo credits file.');
        } else {
            Storage::disk('public')->put($creditsFile, $encodedCredits);
        }

        if ($failed !== []) {
            $this->warn('No usable photo (or download failed) for: '.implode(', ', $failed));
            $this->line('Add these manually to storage/app/public/dishes/ and re-run the seeder.');
        }

        $this->info('Done. Photos: '.Storage::disk('public')->path('dishes'));

        return self::SUCCESS;
    }

    /**
     * Find the best freely licensed photo for a dish: Wikimedia Commons
     * first, Openverse as the fallback source when Commons search is
     * busy, rate limited, or returns nothing usable.
     *
     * @return array{title: string, page: string, thumb: string, license: string, artist: string}|null
     */
    private function findBestImage(string $searchTerm, string $dishName): ?array
    {
        return $this->findOnWikimedia($searchTerm, $dishName)
            ?? $this->findOnOpenverse($searchTerm, $dishName);
    }

    /**
     * Hand-curated pool (database/data/photo-pool.php): consistent healthy
     * meal-prep style photos from Unsplash/Pexels, preferred by the client.
     *
     * @return array{title: string, page: string, thumb: string, license: string, artist: string}|null
     */
    private function findInCuratedPool(string $slug): ?array
    {
        static $pool = null;
        $pool ??= require database_path('data/photo-pool.php');

        $entry = $pool[$slug] ?? null;

        if ($entry === null || ! is_array($entry)) {
            return null;
        }

        return [
            'title' => 'Curated meal-prep photo',
            'page' => (string) ($entry['source'] ?? ''),
            'thumb' => (string) ($entry['url'] ?? ''),
            'license' => (string) ($entry['license'] ?? 'Unknown'),
            'artist' => (string) ($entry['artist'] ?? 'Unknown'),
        ];
    }

    /**
     * Search Wikimedia Commons and pick the most suitable food photo.
     * Backs off politely on 429 rate limiting.
     *
     * @return array{title: string, page: string, thumb: string, license: string, artist: string}|null
     */
    private function findOnWikimedia(string $searchTerm, string $dishName): ?array
    {
        $response = $this->getWithBackoff('https://commons.wikimedia.org/w/api.php', [
            'action' => 'query',
            'generator' => 'search',
            'gsrsearch' => 'filetype:bitmap '.$searchTerm,
            'gsrnamespace' => '6',
            'gsrlimit' => '10',
            'prop' => 'imageinfo',
            'iiprop' => 'url|size|extmetadata',
            'iiurlwidth' => '1200',
            'format' => 'json',
        ]);

        if ($response === null || $response->failed()) {
            return null;
        }

        $pages = $response->json('query.pages') ?? [];
        $best = null;
        $bestScore = -1;

        foreach ($pages as $page) {
            $info = $page['imageinfo'][0] ?? null;

            if ($info === null) {
                continue;
            }

            $title = $page['title'] ?? '';
            $lowerTitle = mb_strtolower($title);
            $width = (int) ($info['width'] ?? 0);
            $height = (int) ($info['height'] ?? 0);
            $license = mb_strtolower($info['extmetadata']['LicenseShortName']['value'] ?? '');

            if ($width < 700 || str_ends_with($lowerTitle, '.svg') || str_ends_with($lowerTitle, '.tif')) {
                continue;
            }

            if ($this->strContainsAny($lowerTitle, self::TITLE_BLACKLIST)) {
                continue;
            }

            if (! $this->isAcceptedLicense($license)) {
                continue;
            }

            // Prefer images whose title mentions the dish words, then landscape-ish photos.
            $nameWords = $this->significantWords(mb_strtolower($dishName.' '.$searchTerm));
            $overlap = count(array_filter($nameWords, fn (string $word) => str_contains($lowerTitle, $word)));
            $ratio = $height > 0 ? $width / $height : 2;

            $score = $overlap * 10;

            if ($ratio >= 1.0 && $ratio <= 1.8) {
                $score += 3;
            }

            $score += min($width / 1000, 3);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = [
                    'title' => $title,
                    'page' => $info['descriptionurl'] ?? 'https://commons.wikimedia.org/wiki/'.rawurlencode($title),
                    // Small originals cannot serve an upscaled 1200px thumb — use the original instead.
                    'thumb' => $width < 1200 ? ($info['url'] ?? $info['thumburl']) : $info['thumburl'],
                    'license' => $info['extmetadata']['LicenseShortName']['value'] ?? 'Unknown',
                    'artist' => trim(strip_tags($info['extmetadata']['Artist']['value'] ?? 'Unknown')),
                ];
            }
        }

        return $best;
    }

    /**
     * Fallback source: Openverse aggregates CC-licensed images from many
     * collections and keeps working when Wikimedia's search cluster is busy.
     *
     * @return array{title: string, page: string, thumb: string, license: string, artist: string}|null
     */
    private function findOnOpenverse(string $searchTerm, string $dishName): ?array
    {
        $maxAttempts = 3;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            usleep(2_000_000);

            try {
                $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                    ->timeout(30)
                    ->connectTimeout(20)
                    ->get('https://api.openverse.org/v1/images/', [
                        'q' => $searchTerm,
                        'license' => 'cc0,pdm,by,by-sa',
                        'page_size' => 10,
                        'extension' => 'jpg',
                    ]);
            } catch (ConnectionException) {
                $this->warn('Openverse connection problem, retrying...');

                continue;
            }

            if ($response->status() === 429) {
                sleep(20 * $attempt);

                continue;
            }

            if ($response->failed()) {
                return null;
            }

            $results = $response->json('results') ?? [];
            $best = null;
            $bestScore = -1;

            foreach ($results as $result) {
                $title = mb_strtolower((string) ($result['title'] ?? ''));
                $width = (int) ($result['width'] ?? 0);
                $height = (int) ($result['height'] ?? 0);
                $license = mb_strtolower((string) ($result['license'] ?? ''));

                if ($width < 700 || ! in_array($license, ['cc0', 'pdm', 'by', 'by-sa'], true)) {
                    continue;
                }

                if ($this->strContainsAny($title, self::TITLE_BLACKLIST)) {
                    continue;
                }

                $nameWords = $this->significantWords(mb_strtolower($dishName.' '.$searchTerm));
                $overlap = count(array_filter(
                    $nameWords,
                    fn (string $word) => str_contains($title, $word),
                ));
                $ratio = $height > 0 ? $width / $height : 2;

                $score = $overlap * 10;

                if ($ratio >= 1.0 && $ratio <= 1.8) {
                    $score += 3;
                }

                $score += min($width / 1000, 3);

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = [
                        'title' => 'Openverse: '.($result['title'] ?? 'Untitled'),
                        'page' => (string) ($result['foreign_landing_url'] ?? ''),
                        'thumb' => (string) ($result['url'] ?? ''),
                        'license' => mb_strtoupper($license).' (Openverse)',
                        'artist' => trim((string) ($result['creator'] ?? 'Unknown')),
                    ];
                }
            }

            return $best;
        }

        return null;
    }

    /**
     * A simpler second-try search phrase: the core dish name (e.g.
     * "halo-halo filipino dessert" falls back to "halo-halo").
     */
    private function fallbackSearchTerm(string $dishName, string $primarySearch): string
    {
        $primaryWords = $this->significantWords(mb_strtolower($primarySearch));
        $nameWords = $this->significantWords(mb_strtolower($dishName));

        // Prefer the dish name if it is shorter and more specific.
        $core = count($nameWords) <= count($primaryWords) ? $nameWords : array_slice($nameWords, 0, 2);

        return implode(' ', $core === [] ? $primaryWords : $core);
    }

    /**
     * Download an image to the public disk.
     */
    private function download(string $url, string $path): bool
    {
        $response = $this->getWithBackoff($url);

        if ($response === null || $response->failed()) {
            return false;
        }

        $body = $response->body();

        if ($body === '' || strlen($body) < 10_000) {
            return false;
        }

        Storage::disk('public')->put($path, $body);

        return true;
    }

    /**
     * GET a URL, sleeping through Wikimedia 429 rate limiting and
     * retrying transport failures.
     *
     * @param  array<string, mixed>  $query
     */
    private function getWithBackoff(string $url, array $query = []): ?Response
    {
        $maxAttempts = 6;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            // Stay under the anonymous API limits between requests.
            usleep(2_500_000);

            try {
                $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                    ->timeout(60)
                    ->connectTimeout(30)
                    ->retry(2, 3000, throw: false)
                    ->get($url, $query);
            } catch (ConnectionException) {
                $this->warn('Connection problem, retrying...');

                continue;
            }

            if ($response->status() !== 429) {
                // MediaWiki returns HTTP 200 with an error payload when its
                // search cluster is busy ("cirrussearch-too-busy-error").
                if ($response->successful() && $response->json('error') !== null) {
                    $this->warn('Wikimedia search busy, backing off...');
                    sleep(min(15 * $attempt, 60));

                    continue;
                }

                return $response;
            }

            $this->warn('Rate limited by Wikimedia, backing off...');
            sleep(min(15 * $attempt, 60));
        }

        return null;
    }

    /**
     * @param  list<string>  $needles
     */
    private function strContainsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function isAcceptedLicense(string $license): bool
    {
        return $this->strContainsAny($license, self::ACCEPTED_LICENSES);
    }

    /**
     * Lowercased words of a phrase, ignoring stopwords and short tokens.
     *
     * @return list<string>
     */
    private function significantWords(string $phrase): array
    {
        $stopwords = ['the', 'and', 'with', 'of', 'a', 'an', 'in', 'on', 'file', 'jpg', 'png'];

        return array_values(array_filter(
            preg_split('/[^a-z0-9]+/', $phrase) ?: [],
            fn (string $word) => $word !== '' && ! in_array($word, $stopwords, true),
        ));
    }
}
