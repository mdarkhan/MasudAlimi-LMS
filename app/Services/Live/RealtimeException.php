<?php

namespace App\Services\Live;

/** Cloudflare Realtime refused or did not answer. The message holds its error code only, never a key. */
class RealtimeException extends \RuntimeException {}
