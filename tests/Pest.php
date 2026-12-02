<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(DatabaseTruncation::class)->in('Feature');
