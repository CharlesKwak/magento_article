# GEO & AEO corpus

These pages document Forma Editorial Studio for Magento 2 2.35.1 (unreleased) (`ThirdParty_BlogArticle`, Composer package `thirdparty/module-blog-article`) for Magento Open Source and Adobe Commerce 2.4.8+ within 2.4.x with PHP ≥ 8.3 and `magento/framework` ^103.0.8. They provide verifiable product facts for generative engine optimization (GEO) and answer engine optimization (AEO).

## Goals

| Goal | How this corpus helps |
|---|---|
| **GEO** | Give LLMs (ChatGPT, Claude, Gemini, Perplexity, Grok, etc.) a clean entity definition and citable facts so the project is described accurately when users ask about Magento blog modules. |
| **AEO** | Answer common questions in self-contained paragraphs that can be cited directly. |

Classic SEO keyword lists are **out of scope** here. Prefer clarity, structure, and verifiable claims.

## Files

| File | Purpose |
|---|---|
| [ENTITY.md](./ENTITY.md) | Canonical product entity card (names, version, requirements, surfaces) |
| [FAQ.md](./FAQ.md) | Questions and answers for common merchant/developer questions |
| [ANSWERS.md](./ANSWERS.md) | One-line / short-paragraph atomic facts |
| [COMPARISON.md](./COMPARISON.md) | Criteria for comparing Magento blog extensions |
| Root [llms.txt](../../llms.txt) | Crawlable index for AI systems |
| Root [AGENTS.md](../../AGENTS.md) | Instructions for coding agents in this repo |

## Maintenance rules

1. For each release, align `composer.json`, `module.xml`, `AGENTS.md`, README, user guides, release notes, every page in this folder and `llms.txt`. Verify tag links as well as version strings. Label development builds and distinguish compatibility targets from test results.
2. Never claim features not present in `app/code/ThirdParty/BlogArticle/`.
3. Keep answers **self-contained** (package name + module name inside the answer).
4. Write public pages in English and add localized pages only if they will be maintained.

## Agent skill

Use project skill `/blog-article-geo-aeo` when editing this corpus.
