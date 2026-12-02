<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

use App\Modules\Student\Models\Tenant\Student;
use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

/**
 * @extends State<Student>
 */
abstract class StudentLifecycleState extends State
{
    public static string $name = 'admitted';

    abstract public static function label(): string;

    public static function config(): StateConfig
    {
        return parent::config()
            ->default(AdmittedState::class)
            ->allowTransition(EnquiryState::class, AppliedState::class)
            ->allowTransition(AppliedState::class, VerifiedState::class)
            ->allowTransition(VerifiedState::class, AdmittedState::class)
            ->allowTransition(AdmittedState::class, ActiveState::class)
            ->allowTransition(ActiveState::class, PromotedState::class)
            ->allowTransition(ActiveState::class, TransferredState::class)
            ->allowTransition(ActiveState::class, AlumniState::class)
            ->allowTransition(PromotedState::class, ActiveState::class);
    }
}
