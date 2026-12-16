<?php

use Symfony\Component\Yaml\Yaml;

it('publishes openapi.json matching api.yaml', function () {
    $published = json_decode(file_get_contents(public_path('api/openapi.json')), true);

    // redocly bundle always adds an empty components object.
    if (($published['components'] ?? null) === []) {
        unset($published['components']);
    }

    expect($published)->toEqual(Yaml::parseFile(base_path('api.yaml')));
});

it('documents every API route', function () {
    $spec = Yaml::parseFile(base_path('api.yaml'));

    expect(array_keys($spec['paths']))->toEqualCanonicalizing(['/getCurrentRate', '/calculateCost']);
});
