# Imagem de conversão do livro: Markdown -> HTML (pandoc) -> PDF (WeasyPrint).
#
# WeasyPrint é usado porque entende "paged media" de verdade: numeração de
# páginas, sumário com número de página (target-counter) e hifenização pt-BR
# (via Pyphen). O pandoc roda em outro container (pandoc/core).
FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PIP_NO_CACHE_DIR=1 \
    PYTHONUNBUFFERED=1

# Dependências nativas do WeasyPrint (Pango/HarfBuzz/Fontconfig) e fontes
# livres usadas no CSS do livro. Sem isso, o PDF sai sem texto acentuado.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpango-1.0-0 \
        libpangoft2-1.0-0 \
        libharfbuzz-subset0 \
        libfontconfig1 \
        fonts-dejavu-core \
        fonts-liberation \
        poppler-utils \
    && rm -rf /var/lib/apt/lists/*

# Versões fixas: o layout do PDF não pode mudar sozinho entre builds.
# pydyf 0.11 removeu a API que o WeasyPrint 62 usa (AttributeError: transform).
RUN pip install "weasyprint==62.3" "pydyf==0.10.0"

WORKDIR /data

ENTRYPOINT ["weasyprint"]
