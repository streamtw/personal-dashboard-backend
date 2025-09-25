<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Arr;

class CrawlTenlongRecent extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'crawl:tenlong-recent {--json : Output JSON instead of table}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Crawl Tenlong recent books page and output recent items';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $url = 'https://www.tenlong.com.tw/zh_tw/recent';
        $asJson = (bool) $this->option('json');

        $this->info("Fetching: {$url}");

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; PersonalDashboardBot/1.0; +https://example.com)'
            ])->get($url);
        } catch (\Throwable $e) {
            $this->error('HTTP request failed: ' . $e->getMessage());
            return self::FAILURE;
        }

        if (!$response->ok()) {
            $this->error('Failed to fetch page. HTTP ' . $response->status());
            return self::FAILURE;
        }

        $html = $response->body();

        // Parse HTML using DOMDocument + DOMXPath (no extra dependencies required)
        $dom = new \DOMDocument();
        // Suppress warnings due to malformed HTML
        @$dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($dom);

        $xpathForBook = "//li[contains(concat(' ', normalize-space(@class), ' '), ' single-book ')]";

        $items = [];

        foreach ($xpath->query($xpathForBook) as $node) { /** @var \DOMElement $node */
            $titleTag = $node->getElementsByTagName('strong')->item(0)->getElementsByTagName('a')->item(0);
            $pricingTag = collect($node->getElementsByTagName('div'))->first(fn ($tag) => $tag->getAttribute('class') === 'pricing');
            $items[] = [
                'title' => $titleTag->textContent,
                'url' => $titleTag->getAttribute('href'),
                'id' => str_replace('/products/', '', parse_url($titleTag->getAttribute('href'), PHP_URL_PATH)),
                'original_price' => $pricingTag->getElementsByTagName('del')->item(0)->textContent,
                'discounted_price' => $this->getVisibleText($pricingTag),
                'debug' => collect($pricingTag->childNodes)->filter(fn ($node) => $node->nodeType === XML_TEXT_NODE)->count(),
            ];
        }

        if (empty($items)) {
            $this->warn('No items found. The page structure may have changed.');
        }

        if ($asJson) {
            $this->line(json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            $this->outputTable($items);
        }

        return self::SUCCESS;
    }

    private function outputTable(array $items): void
    {
        $visibleFields = [
            'title' => 'Title',
            // 'url' => 'URL',
            'id' => 'ID',
            'original_price' => 'Original Price',
            'discounted_price' => 'Discounted Price',
            // 'debug' => 'Debug',
        ];
        $this->table(
            array_values($visibleFields),
            array_map(fn ($item) => array_values(Arr::only($item, array_keys($visibleFields))), $items)
        );
    }

    private function getVisibleText(\DOMElement $element): string
    {
        return collect($element->childNodes)
            ->filter(fn ($node) => $node->nodeType === XML_TEXT_NODE)
            ->map(fn ($node) => trim(str_replace("\n", '', $node->textContent)))
            ->filter(fn ($text) => $text !== '')
            ->first();
    }
}
