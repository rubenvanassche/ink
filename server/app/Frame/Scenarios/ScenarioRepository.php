<?php

namespace App\Frame\Scenarios;

use App\Frame\Data\CatalogueData;
use App\Frame\Data\DayWeatherData;
use App\Frame\Data\FrameData;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ScenarioRepository
{
    /** @return array<int, string> */
    public function slugs(): array
    {
        return collect(File::glob(resource_path('scenarios/*.json')))
            ->map(fn (string $path) => pathinfo($path, PATHINFO_FILENAME))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Samples are extra scenarios that only the ink options page uses, for elements that the
     * six design scenarios do not show. They are not listed in slugs().
     *
     * @return array<int, string>
     */
    public function sampleSlugs(): array
    {
        return collect(File::glob(resource_path('scenarios/samples/*.json')))
            ->map(fn (string $path) => pathinfo($path, PATHINFO_FILENAME))
            ->sort()
            ->values()
            ->all();
    }

    public function find(string $slug): FrameData
    {
        if (in_array($slug, $this->slugs(), true)) {
            return FrameData::from($this->read(resource_path("scenarios/{$slug}.json")));
        }

        if (in_array($slug, $this->sampleSlugs(), true)) {
            return FrameData::from($this->read(resource_path("scenarios/samples/{$slug}.json")));
        }

        throw new NotFoundHttpException("Scenario `{$slug}` does not exist.");
    }

    /*
     * The forecast a scenario stands for, for the date card rules. Only scenarios with a
     * weather card need one; the frame itself does not read it.
     */
    public function weather(string $slug): ?DayWeatherData
    {
        if (! in_array($slug, $this->slugs(), true)) {
            throw new NotFoundHttpException("Scenario `{$slug}` does not exist.");
        }

        $weather = $this->read(resource_path("scenarios/{$slug}.json"))['weather'] ?? null;

        return $weather === null ? null : DayWeatherData::from($weather);
    }

    public function catalogue(): CatalogueData
    {
        return CatalogueData::from($this->read(resource_path('scenarios/catalogue/catalogue.json')));
    }

    /** @return array<string, mixed> */
    protected function read(string $path): array
    {
        return json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
