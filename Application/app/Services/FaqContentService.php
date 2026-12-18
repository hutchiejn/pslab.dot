<?php

namespace App\Services;

class FaqContentService
{
    public function landingFaqs(): array
    {
        return $this->faqs('faqs');
    }

    public function automationFaqs(): array
    {
        return $this->faqs('automation_faqs');
    }

    private function faqs(string $key): array
    {
        $faqs = config('landing.' . $key, []);

        if (!is_array($faqs)) {
            return [];
        }

        $siteName = (string) (data_get(settings('general'), 'site_name') ?: config('app.name', 'Tradeless'));

        return collect($faqs)
            ->filter(function ($faq): bool {
                return is_array($faq)
                    && filled($faq['question'] ?? null)
                    && filled($faq['answer'] ?? null);
            })
            ->map(function (array $faq) use ($siteName): array {
                return [
                    'question' => str_ireplace(['PineScriptLab', 'PineScript Lab'], $siteName, (string) $faq['question']),
                    'answer' => str_ireplace(['PineScriptLab', 'PineScript Lab'], $siteName, (string) $faq['answer']),
                ];
            })
            ->values()
            ->all();
    }
}
