<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Laravel\Tests;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;
use Otaqq\ChunkedImport\Phase;
use Otaqq\ChunkedImport\State;

final class ProgressComponentTest extends TestCase
{
    private const TAG = '<x-chunked-import::progress :import="$import" step="/step?a=1&b=2" next="/next" complete="/complete" class="box" />';

    public function test_hands_the_state_to_the_script(): void
    {
        $xpath = $this->render(self::TAG);
        $root = $xpath->query('//*[@data-ci-progress]')->item(0);
        $settings = json_decode($root->getAttribute('data-ci-progress'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('box', $root->getAttribute('class'));
        $this->assertSame('/step?a=1&b=2', $settings['step']);
        $this->assertSame(['phase' => 'saving', 'position' => 100, 'total' => 250, 'running' => true], $settings['state']);
        $this->assertSame('Saving', $settings['labels']['saving']);
        $this->assertSame('import-id', $xpath->query('//form[@action="/complete"]/input[@name="token"]')->item(0)->getAttribute('value'));
    }

    public function test_has_every_part_the_script_looks_for(): void
    {
        $xpath = $this->render(self::TAG);
        preg_match_all("/part\('(\w+)'\)/", $this->script($xpath), $parts);
        foreach (array_unique($parts[1]) as $part) {
            $this->assertSame(1, $xpath->query("//*[@data-ci-progress]//*[@data-ci-{$part}]")->length, $part);
        }
    }

    public function test_labels_can_be_replaced_and_follow_the_locale(): void
    {
        $this->app->setLocale('ja');
        $root = $this->render(str_replace('/>', ':labels="[\'saving\' => \'保存中\']" />', self::TAG))->query('//*[@data-ci-progress]')->item(0);
        $labels = json_decode($root->getAttribute('data-ci-progress'), true)['labels'];

        $this->assertSame(['確認中', '保存中'], [$labels['checking'], $labels['saving']]);
    }

    public function test_the_script_is_written_once_with_the_nonce(): void
    {
        Vite::useCspNonce('abc');
        $scripts = $this->render(self::TAG.self::TAG)->query('//script');

        $this->assertSame(1, $scripts->length);
        $this->assertSame('module', $scripts->item(0)->getAttribute('type'));
        $this->assertSame('abc', $scripts->item(0)->getAttribute('nonce'));
    }

    private function render(string $template): DOMXPath
    {
        $html = Blade::render($template, ['import' => new State('import-id', 'ann', 250, phase: Phase::Saving, position: 100)]);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR);

        return new DOMXPath($document);
    }

    private function script(DOMXPath $xpath): string
    {
        return $xpath->query('//script')->item(0)->textContent;
    }
}
