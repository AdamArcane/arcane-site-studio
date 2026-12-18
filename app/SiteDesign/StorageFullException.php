<?php

namespace App\SiteDesign;

use RuntimeException;

/** A website has no image storage left for what it is adding. */
final class StorageFullException extends RuntimeException {}
