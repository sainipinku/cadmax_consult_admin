<?php

namespace App\Observers\Notifications;

use App\Models\VehicleAssignment;
use App\Services\Notifications\FleetAndTeamNotificationCoordinator;
use Illuminate\Support\Facades\Schema;

class VehicleAssignmentObserver
{
    public function created(VehicleAssignment $assignment): void
    {
        if (! $this->isReady()) {
            return;
        }

        app(FleetAndTeamNotificationCoordinator::class)
            ->notifyVehicleAndDriverAssigned($assignment, notifyDriver: true, notifyTeam: true);
    }

    public function updated(VehicleAssignment $assignment): void
    {
        if (! $this->isReady()) {
            return;
        }

        $driverChanged = $assignment->wasChanged('driver_member_id') && $assignment->driver_member_id !== null;
        $vehicleChanged = $assignment->wasChanged('vehicle_id');

        if ($driverChanged || $vehicleChanged) {
            app(FleetAndTeamNotificationCoordinator::class)
                ->notifyVehicleAndDriverAssigned($assignment, notifyDriver: $driverChanged, notifyTeam: true);
        }
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications') && Schema::hasTable('notification_cooldowns');
    }
}
