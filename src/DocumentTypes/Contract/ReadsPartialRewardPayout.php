<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\DocumentTypes\Contract;

use Octfx\ScDataDumper\Helper\Element;

trait ReadsPartialRewardPayout
{
    public function getPartialRewardPayout(): ?array
    {
        $ranges = $this->getAll('partialRewardPayout/PartialContractRewards/percentageThresholds/PartialContractRewardRange');

        if ($ranges === []) {
            return null;
        }

        return [
            'ranges' => array_map($this->readPartialRewardPayoutRange(...), $ranges),
            'objective_contributions' => $this->readPartialRewardPayoutObjectiveContributions(),
        ];
    }

    private function readPartialRewardPayoutRange(Element $range): array
    {
        $reputationMultipliers = array_map(
            static fn (Element $adjustment): array => [
                'reputation_scope' => $adjustment->get('@reputationScope'),
                'reputation_reward_multiplier' => $adjustment->get('@reputationRewardMultiplier'),
            ],
            $range->getAll('reputationMultipliers/PartialContractRewardRepAdjustment'),
        );

        return [
            'min_percentage' => $range->get('@minPercentage'),
            'max_percentage' => $range->get('@maxPercentage'),
            'currency_reward_multiplier' => $range->get('@currencyRewardMultiplier'),
            'reputation_multipliers' => $reputationMultipliers !== [] ? $reputationMultipliers : null,
        ];
    }

    private function readPartialRewardPayoutObjectiveContributions(): array
    {
        $contributions = [];

        foreach ($this->getAll('objectiveTokens/ObjectiveToken') as $token) {
            $objectiveId = $token->get('@id');
            $contribution = $token->get('rewardContribution/ObjectiveRewardContribution_PercentOfMission');

            if ($objectiveId === null || ! $contribution instanceof Element) {
                continue;
            }

            $percentage = $contribution->get('@percentContribution');
            $enabled = $contribution->get('@doPartialRewardPayout');

            if ($percentage === null && $enabled === null) {
                continue;
            }

            $contributions[] = [
                'objective_id' => $objectiveId,
                'percent_contribution' => $percentage,
                'do_partial_reward_payout' => $enabled !== null ? (int) $enabled === 1 : null,
            ];
        }

        return $contributions;
    }
}
