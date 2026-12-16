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

it('describes every JSON answer with a schema', function () {
    $spec = Yaml::parseFile(base_path('api.yaml'));

    foreach ($spec['paths'] as $path => $operations) {
        foreach ($operations['get']['responses'] as $status => $response) {
            foreach ($response['content'] ?? [] as $content) {
                expect($content)->toHaveKey('schema', message: "{$path} {$status} has no schema");
            }
        }
    }
});

it('documents every API route', function () {
    $spec = Yaml::parseFile(base_path('api.yaml'));

    expect(array_keys($spec['paths']))->toEqualCanonicalizing(['/getCurrentRate', '/calculateCost']);
});
