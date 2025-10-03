<?php
namespace Shabakah\Domain\Repositories;

use Shabakah\Domain\Contracts\ProjectRepository;
use Shabakah\Domain\Models\Project;

class EloquentProjectRepository implements ProjectRepository {
    public function find(int $id): Project
    {
        return Project::findOrFail($id);
    }
}
