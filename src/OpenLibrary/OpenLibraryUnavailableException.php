<?php

declare(strict_types=1);

namespace App\OpenLibrary;

/** Open Library ne répond pas (réseau, délai dépassé, erreur serveur) : rien n'est importé. */
final class OpenLibraryUnavailableException extends \RuntimeException
{
}
