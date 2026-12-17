<?php
declare(strict_types=1);

namespace NSXCA;

/** The site database isn't configured or can't be reached. */
final class DbUnavailable extends \RuntimeException
{
}
