<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Comment;
use App\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @template TDeclaringModel of Model
 */
interface Commentable
{
    /**
     * @return MorphMany<Comment, TDeclaringModel>
     */
    public function comments(): MorphMany;

    public function commentTeam(): ?Team;
}
