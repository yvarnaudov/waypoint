<?php

namespace App\Actions;

use Spatie\LaravelPasskeys\Actions\ConfigureCeremonyStepManagerFactoryAction;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;

/**
 * The WebAuthn library insists on https, but browsers treat http://localhost as a secure context, and that is how the
 * app runs on a developer's machine. Any other address still has to be https.
 */
class ConfigurePasskeyCeremony extends ConfigureCeremonyStepManagerFactoryAction
{
    public function execute(): CeremonyStepManagerFactory
    {
        $factory = parent::execute();
        $factory->setSecuredRelyingPartyId(['localhost']);

        return $factory;
    }
}
