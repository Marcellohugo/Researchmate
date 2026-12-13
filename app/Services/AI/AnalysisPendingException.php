<?php

declare(strict_types=1);

namespace App\Services\AI;

/** Menandakan checkpoint analisis sudah tersimpan dan pekerjaan perlu dilanjutkan pada job berikutnya. */
class AnalysisPendingException extends \RuntimeException {}
