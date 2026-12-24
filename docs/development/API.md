# API Documentation

The public, API-key API is documented in `docs/api/`:

- `docs/api/README.md`: authentication, scopes, endpoints, webhooks, errors
- `docs/api/QUICKSTART.md`: first post in a few minutes
- `docs/api/openapi.yaml`: OpenAPI 2.0.0 specification
- `docs/api/postman-collection.json`: Postman collection
- `docs/api/CHANGELOG.md`: API changes

The dashboard uses session-authenticated routes under `/api/v1` (workspaces, team, billing,
assistant, staff pages). They are internal to the frontend and not part of the public contract.
List them with:

```bash
cd backend && php artisan route:list --path=api/v1
```

`tests/contract/fixtures/laravel-routes.json` is the reviewed snapshot of every `/api/v1` route
with its auth kind (`session`, `api_key`, `public`); see `docs/development/TESTING.md`.
