<?php

/**
 * CLAUDE.md se carga en cada petición del agente: lo esencial y un índice, con el detalle en docs/claude/.
 * Estos tests evitan que vuelva a crecer sin darse cuenta y que el índice apunte a archivos que no existen.
 *
 * El límite se mide sobre el contenido propio, sin el bloque <laravel-boost-guidelines> que regenera
 * `php artisan boost:update`: ese bloque puede crecer por una actualización de Boost sin que nadie
 * haya agregado nada propio, y no debe hacer fallar este test.
 */
const CLAUDE_MD_OWN_CONTENT_MAX_CHARS = 25_000;

const BOOST_GUIDELINES_OPEN_TAG = '<laravel-boost-guidelines>';

const BOOST_GUIDELINES_CLOSE_TAG = '</laravel-boost-guidelines>';

/**
 * Contenido de CLAUDE.md sin el bloque de Boost (abierto y cerrado por sus etiquetas).
 */
function claudeMdWithoutBoostBlock(): string
{
    $content = file_get_contents(dirname(__DIR__, 2).'/CLAUDE.md');

    $start = strpos($content, BOOST_GUIDELINES_OPEN_TAG);
    $end = strpos($content, BOOST_GUIDELINES_CLOSE_TAG);

    if ($start === false || $end === false) {
        throw new RuntimeException(
            'No se encontraron las etiquetas '.BOOST_GUIDELINES_OPEN_TAG.' / '.BOOST_GUIDELINES_CLOSE_TAG.
            ' en CLAUDE.md. Si `php artisan boost:update` cambió el formato del bloque, actualizar este test.'
        );
    }

    $end += strlen(BOOST_GUIDELINES_CLOSE_TAG);

    return substr($content, 0, $start).substr($content, $end);
}

/**
 * Archivos de docs/claude/ que nombra el índice de CLAUDE.md.
 *
 * @return list<string>
 */
function claudeIndexedDocs(): array
{
    preg_match_all('#docs/claude/[a-z0-9-]+\.md#', file_get_contents(dirname(__DIR__, 2).'/CLAUDE.md'), $matches);

    return array_values(array_unique($matches[0]));
}

it('CLAUDE.md no pasa de 25.000 caracteres de contenido propio, sin el bloque de Boost (el detalle va en docs/claude/)', function () {
    $length = mb_strlen(claudeMdWithoutBoostBlock());

    expect($length)->toBeLessThan(CLAUDE_MD_OWN_CONTENT_MAX_CHARS);
});

it('cada archivo que nombra el índice de CLAUDE.md existe', function () {
    $missing = array_values(array_filter(
        claudeIndexedDocs(),
        fn (string $path) => ! is_file(dirname(__DIR__, 2).'/'.$path),
    ));

    expect(claudeIndexedDocs())->not->toBeEmpty()
        ->and($missing)->toBe([]);
});

it('cada archivo de docs/claude/ figura en el índice de CLAUDE.md', function () {
    $files = array_map(
        fn (string $path) => 'docs/claude/'.basename($path),
        glob(dirname(__DIR__, 2).'/docs/claude/*.md'),
    );

    expect(array_values(array_diff($files, claudeIndexedDocs())))->toBe([]);
});
