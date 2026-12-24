<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Assistant\Contracts\AssistantTool;
use App\Modules\Assistant\Data\AssistantContext;

/** Fixed answers about how PayToSocial works, so the model does not have to guess. */
final class GetHelp implements AssistantTool
{
    public function name(): string
    {
        return 'get_help';
    }

    public function description(): string
    {
        return 'Get accurate facts about PayToSocial for one topic before answering product questions.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'topic' => ['type' => 'string', 'enum' => array_keys($this->topics()), 'description' => 'The topic the user asked about.'],
            ],
            'required' => ['topic'],
        ];
    }

    public function run(AssistantContext $context, array $arguments): array
    {
        $topic = $arguments['topic'] ?? null;

        return is_string($topic) && isset($this->topics()[$topic])
            ? ['topic' => $topic, 'text' => $this->topics()[$topic]]
            : ['error' => 'Unknown topic. Use one of: '.implode(', ', array_keys($this->topics())).'.'];
    }

    /** @return array<string, string> */
    private function topics(): array
    {
        $price = '$'.number_format((int) config('paytosocial.billing.price_cents') / 100);
        $trialDays = (int) config('paytosocial.billing.trial_days');

        return [
            'pricing' => "One plan: {$price} per month for unlimited posts and accounts. New accounts get a {$trialDays}-day free trial with no card.",
            'billing' => 'Manage the plan, card, and invoices in Settings > Billing. After the trial or a cancelled plan, the workspace stays readable but nothing is published until you subscribe.',
            'scheduling' => 'Posts can go to several accounts at once and must be scheduled at least five minutes ahead. Failed accounts can be retried from the post page.',
            'platforms' => 'Supported: X (Twitter), LinkedIn, Facebook Pages, Instagram, Threads, YouTube, TikTok, and Pinterest. Connect them in Dashboard > Accounts.',
            'workspace' => 'A workspace holds its own accounts, posts, and team. Switch workspaces from the sidebar.',
            'team' => 'Owners and admins invite members and manage settings; members create and publish posts; viewers can only read.',
            'general' => 'PayToSocial schedules and publishes posts to many social accounts from one place.',
        ];
    }
}
