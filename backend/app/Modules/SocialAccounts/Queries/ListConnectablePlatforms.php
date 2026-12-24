<?php

namespace App\Modules\SocialAccounts\Queries;

/** The platforms customers are offered: switched-off ones are left out, and ones not built yet are not connectable. */
class ListConnectablePlatforms
{
    public function __construct(private ListPlatformSwitches $switches) {}

    /** @return list<array{platform: string, name: string, connectable: bool}> */
    public function execute(): array
    {
        $platforms = [];

        foreach ($this->switches->execute() as $switch) {
            if ($switch['enabled']) {
                $platforms[] = ['platform' => $switch['platform'], 'name' => $switch['name'], 'connectable' => $switch['available']];
            }
        }

        return $platforms;
    }
}
