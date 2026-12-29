<?php

namespace App\Actions\Readiness;

use App\Models\ComplianceRequirement;
use App\Models\Enterprise;
use App\Models\EnterpriseComplianceRecord;
use App\Models\ReadinessAssessment;
use App\Models\ReadinessRuleSet;
use App\Models\User;

/**
 * When readiness rules are published, start a draft assessment per enterprise that
 * already had a finalized score, so advisors can review against the new rules.
 * Outcomes come from current enterprise data — never copied from the old assessment.
 */
class CreateAssessmentsForPublishedRules
{
    public function execute(ReadinessRuleSet $ruleSet, User $actor): int
    {
        $ruleSet->load('criteria');
        $created = 0;

        $enterpriseIds = ReadinessAssessment::query()
            ->where('status', ReadinessAssessment::STATUS_FINALIZED)
            ->where('readiness_rule_set_id', '!=', $ruleSet->id)
            ->select('enterprise_id')
            ->distinct()
            ->pluck('enterprise_id');

        foreach ($enterpriseIds as $enterpriseId) {
            if (ReadinessAssessment::query()
                ->where('enterprise_id', $enterpriseId)
                ->where('readiness_rule_set_id', $ruleSet->id)
                ->exists()) {
                continue;
            }

            $enterprise = Enterprise::query()->find($enterpriseId);
            if ($enterprise === null) {
                continue;
            }

            $assessment = ReadinessAssessment::query()->create([
                'enterprise_id' => $enterprise->id,
                'readiness_rule_set_id' => $ruleSet->id,
                'status' => ReadinessAssessment::STATUS_DRAFT,
                'assessed_by' => $actor->id,
            ]);

            foreach ($ruleSet->criteria as $criterion) {
                [$outcome, $versionId] = $this->prefill($enterprise, $criterion->compliance_requirement_id);
                $assessment->results()->create([
                    'readiness_criterion_id' => $criterion->id,
                    'compliance_requirement_version_id' => $versionId,
                    'outcome' => $outcome,
                ]);
            }

            $created++;
        }

        return $created;
    }

    /** @return array{0:string,1:int|null} */
    private function prefill(Enterprise $enterprise, ?int $requirementId): array
    {
        if ($requirementId === null) {
            return ['missing', null];
        }
        $record = EnterpriseComplianceRecord::query()
            ->where('enterprise_id', $enterprise->id)
            ->where('compliance_requirement_id', $requirementId)
            ->first();
        $versionId = ComplianceRequirement::query()->find($requirementId)?->currentVersion()?->id;

        if ($record === null || $record->compliance_requirement_version_id !== $versionId) {
            return ['missing', $versionId];
        }

        return [$record->isCompleted() ? 'met' : 'not_met', $versionId];
    }
}