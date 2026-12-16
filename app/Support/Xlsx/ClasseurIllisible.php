<?php

namespace App\Support\Xlsx;

use RuntimeException;

/** Le fichier n'est pas un classeur Excel (.xlsx) lisible ; le message s'affiche tel quel. */
class ClasseurIllisible extends RuntimeException {}
