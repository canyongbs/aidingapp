<?php

namespace AidingApp\Project\Actions;

use AidingApp\Project\Models\Project;
use Illuminate\Support\Facades\DB;

class DuplicateProject
{
    public function __invoke(Project $project, string $name): Project
    {
        return DB::transaction(function () use ($project, $name): Project {
            $duplicate = $project->withoutRelations()->replicate(['created_by_type', 'created_by_id', 'archived_at']);
            $duplicate->name = $name;
            $duplicate->save();

            $duplicate->managerUsers()->attach($project->managerUsers()->pluck('users.id'));
            $duplicate->managerDepartments()->attach($project->managerDepartments()->pluck('departments.id'));
            $duplicate->auditorUsers()->attach($project->auditorUsers()->pluck('users.id'));
            $duplicate->auditorDepartments()->attach($project->auditorDepartments()->pluck('departments.id'));
            $duplicate->guestContacts()->attach($project->guestContacts()->pluck('contacts.id'));
            $duplicate->guestOrganizations()->attach($project->guestOrganizations()->pluck('organizations.id'));

            return $duplicate;
        });
    }
}
