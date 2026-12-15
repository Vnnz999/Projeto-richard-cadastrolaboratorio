#!/usr/bin/env bash
# Gera livro/build/livro.pdf a partir dos capítulos em livro/src/*.md.
#
# Uso:
#   ./livro/build.sh             # gera o PDF
#   ./livro/build.sh --limpar    # remove build/ antes de gerar
#   ./livro/build.sh --atualizar # reconstrói a imagem, baixando a base de novo
#
# Requisitos: Docker. As imagens são baixadas/construídas na primeira execução
# e ficam em cache (funciona offline depois disso). Base nova só entra com
# --atualizar, que é por onde chega correção de segurança do Python, do Pango
# ou do WeasyPrint.
set -euo pipefail

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BUILD="$RAIZ/build"
SRC="$RAIZ/src"

LIMPAR=0
ATUALIZAR=0
for ARG in "$@"; do
    case "$ARG" in
        --limpar) LIMPAR=1 ;;
        --atualizar) ATUALIZAR=1 ;;
        *) echo "uso: $0 [--limpar] [--atualizar]" >&2; exit 1 ;;
    esac
done

if [ "$LIMPAR" -eq 1 ]; then
    rm -rf "$BUILD"
fi

mkdir -p "$BUILD"

mapfile -t CAPITULOS < <(find "$SRC" -maxdepth 1 -name '*.md' | sort)
if [ "${#CAPITULOS[@]}" -eq 0 ]; then
    echo "erro: nenhum capítulo em $SRC" >&2
    exit 1
fi

USUARIO="$(id -u):$(id -g)"
cd "$RAIZ"

# Estilo do livro: travessão é exceção. O build não falha, só avisa.
TRAVESSOES=$(grep -o '—' "$SRC"/*.md | wc -l || true)
if [ "$TRAVESSOES" -gt 0 ]; then
    echo "aviso: $TRAVESSOES travessão(ões) em src/ (ver 'Voz e estilo' no README)" >&2
fi

# A imagem é construída uma vez e reaproveitada. --atualizar baixa a base antes
# de reconstruir: é assim que uma correção de segurança chega ao PDF.
PULL=()
if [ "$ATUALIZAR" -eq 1 ]; then
    PULL=(--pull)
fi

if [ "${#PULL[@]}" -gt 0 ] || ! docker image inspect livro-pdf:local >/dev/null 2>&1; then
    echo "== imagem livro-pdf:local =="
    docker build "${PULL[@]}" -t livro-pdf:local "$RAIZ/docker"
fi

echo "== 1/2 Markdown -> HTML (pandoc, ${#CAPITULOS[@]} arquivos) =="
docker run --rm --user "$USUARIO" -e HOME=/tmp \
    -v "$RAIZ":/data -w /data \
    pandoc/core:latest \
        --from markdown+smart+fenced_divs+bracketed_spans+footnotes+definition_lists \
        --to html5 \
        --standalone \
        --embed-resources \
        --toc --toc-depth=2 \
        --metadata-file metadata.yaml \
        --css estilos/livro.css \
        --syntax-highlighting=tango \
        --resource-path=src \
        --output build/livro.html \
        "${CAPITULOS[@]#$RAIZ/}"

echo "== 2/2 HTML -> PDF (WeasyPrint) =="
docker run --rm --user "$USUARIO" -e HOME=/tmp \
    -v "$RAIZ":/data \
    livro-pdf:local \
    /data/build/livro.html /data/build/livro.pdf

echo
echo "PDF gerado: $BUILD/livro.pdf"
ls -lh "$BUILD/livro.pdf"
