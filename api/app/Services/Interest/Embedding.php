<?php

namespace App\Services\Interest;

class Embedding
{
    /** Stored with every vector; a different model means vectors are not comparable and must be rebuilt. */
    public const MODEL = 'all-MiniLM-L6-v2';

    public const DIMENSIONS = 384;
}
