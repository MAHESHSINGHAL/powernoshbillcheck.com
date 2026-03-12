# CLAUDE.md — AI Assistant Guide for powernoshbillcheck.com

This file provides context and conventions for AI assistants (Claude Code and similar tools) working in this repository.

---

## Project Overview

**powernoshbillcheck.com** is a newly initialized project. As of the initial commit, the repository contains only a `README.md` placeholder. This CLAUDE.md will be updated as the project evolves.

- **Repository**: `powernoshbillcheck.com`
- **Primary branch**: `main`
- **Development branches**: `claude/*` prefix for AI-assisted feature branches

---

## Repository Structure

```
powernoshbillcheck.com/
├── CLAUDE.md        # This file — AI assistant guide
└── README.md        # Project description
```

As source code, configuration, and tooling are added, this section should be updated to reflect the actual structure.

---

## Git Workflow

### Branching

- **`main`** — production-ready code; never push directly without review
- **`master`** — legacy default branch (prefer `main` for new work)
- **`claude/<description>-<session-id>`** — AI-assisted feature branches

### Branch Naming for AI Sessions

Branches must follow the pattern:
```
claude/<short-description>-<session-id>
```

Example: `claude/claude-md-mmnn2pax16mlljoz-t9rm8`

### Commit Messages

Write clear, descriptive commit messages in the imperative mood:

```
Add user authentication module
Fix bill parsing for multi-page PDFs
Update CLAUDE.md with project structure
```

Avoid vague messages like `fix stuff` or `WIP`.

### Push Commands

Always push with upstream tracking:

```bash
git push -u origin <branch-name>
```

Retry on network failure with exponential backoff (2s, 4s, 8s, 16s — up to 4 retries).

---

## Development Conventions

Since the tech stack has not yet been decided, the following are general conventions to apply once the stack is chosen.

### General Principles

- Keep solutions simple and focused — avoid over-engineering
- Do not add features, error handling, or abstractions beyond what is directly requested
- Prefer editing existing files over creating new ones
- Remove unused code rather than commenting it out or adding backward-compat shims

### Security

- Never commit secrets, API keys, or credentials — use environment variables
- Validate input at system boundaries (user input, external APIs)
- Avoid OWASP Top 10 vulnerabilities: SQL injection, XSS, command injection, etc.

### Code Quality

- Write self-documenting code; only add comments where logic is non-obvious
- Do not add docstrings or type annotations to code you did not modify
- Do not create helpers or abstractions for one-time operations

---

## Environment Configuration

No `.env` or environment configuration exists yet.

When created, document required variables here. Example pattern:

```
# .env.example
DATABASE_URL=
API_KEY=
PORT=3000
```

**Never commit `.env` files.** Add them to `.gitignore`.

---

## Testing

No test setup exists yet.

When tests are added, document:
- Test runner and command (e.g., `npm test`, `pytest`, `go test ./...`)
- Test file naming conventions
- How to run a single test vs. the full suite

---

## Build & Deployment

No build or deployment scripts exist yet.

When added, document:
- How to install dependencies
- How to build for production
- How to run locally in development mode
- Deployment target and process

---

## Updating This File

Keep CLAUDE.md current as the project grows:

1. **When adding a new dependency** — note it in the tech stack section
2. **When establishing a new convention** — add it to the relevant section
3. **When the directory structure changes significantly** — update the structure tree
4. **When CI/CD is set up** — document the pipeline and checks
5. **When environment variables change** — update the env config section

---

*Last updated: 2026-03-12 | Branch: claude/claude-md-mmnn2pax16mlljoz-t9rm8*
