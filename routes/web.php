<?php

use Illuminate\Support\Facades\Route;

/*
 * Routes du site : public, espace adhérent (/espace), espace de gestion (/gestion).
 * Les droits sont vérifiés côté serveur (middlewares et politiques), jamais seulement à l'affichage.
 */
