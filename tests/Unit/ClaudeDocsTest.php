<?php

/**
 * CLAUDE.md se carga en cada petición del agente: lo esencial y un índice, con el detalle en docs/claude/.
 * Estos tests evitan que vuelva a crecer sin darse cuenta y que el índice apunte a archivos que no existen.
 */
const CLAUDE_MD_MAX_CHARS = 30_000;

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

it('CLAUDE.md no pasa de 30.000 caracteres (el detalle va en docs/claude/)', function () {
    $length = mb_strlen(file_get_contents(dirname(__DIR__, 2).'/CLAUDE.md'));

    expect($length)->toBeLessThan(CLAUDE_MD_MAX_CHARS);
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
