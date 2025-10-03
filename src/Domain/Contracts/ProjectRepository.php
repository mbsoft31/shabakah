<?php
namespace Shabakah\Domain\Contracts;

use Shabakah\Domain\Models\Project;

interface ProjectRepository {
    public function find(int $id): Project;
}
