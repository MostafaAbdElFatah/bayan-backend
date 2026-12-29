export const ERD_SAMPLE_DBML = `---
diagram_type: erd
title: BAYAN Knowledge Base ERD
---

Project bayan_db {
  database_type: 'PostgreSQL'
  Note: 'Sample schema for BAYAN Q&A Knowledge Base'
}

Enum content_status {
  draft
  pending_review
  published
  archived
}

Table users [headercolor: #0d9488] {
  id bigint [pk, increment]
  name varchar(120) [not null]
  email varchar(180) [not null, unique]
  is_active boolean [not null, default: true]
  created_at timestamp
}

Table categories [headercolor: #2563eb] {
  id bigint [pk, increment]
  parent_id bigint
  slug varchar(120) [not null, unique]
  name varchar(160) [not null]
}

Table questions [headercolor: #7c3aed] {
  id bigint [pk, increment]
  author_id bigint [not null]
  category_id bigint [not null]
  title varchar(255) [not null]
  status content_status [not null, default: 'draft']
  published_at timestamp

  indexes {
    (status, published_at) [name: 'questions_status_pub_idx']
  }
}

Table answers [headercolor: #7c3aed] {
  id bigint [pk, increment]
  question_id bigint [not null]
  author_id bigint [not null]
  body text [not null]
  is_verified boolean [not null, default: false]
}

Table tags [headercolor: #d97706] {
  id bigint [pk, increment]
  slug varchar(100) [not null, unique]
  label varchar(100) [not null]
}

Table question_tag [headercolor: #d97706] {
  question_id bigint [not null]
  tag_id bigint [not null]

  indexes {
    (question_id, tag_id) [pk]
  }
}

TableGroup Identity [color: #0d9488] {
  users
}

TableGroup Content [color: #7c3aed] {
  questions
  answers
}

TableGroup Taxonomy [color: #d97706] {
  categories
  tags
  question_tag
}

Ref: categories.parent_id >? categories.id [delete: set null]
Ref: questions.author_id > users.id
Ref: questions.category_id > categories.id
Ref: answers.question_id > questions.id [delete: cascade]
Ref: answers.author_id > users.id
Ref: question_tag.question_id > questions.id [delete: cascade]
Ref: question_tag.tag_id > tags.id [delete: cascade]
`;

export const ARCH_SAMPLE_DBML = `---
diagram_type: arch
title: BAYAN Platform Architecture
direction: LR
---

Table web_app [icon: web, color: #2563eb, note: 'Inertia v3 + React 19 SPA'] {
  runtime vite
  protocol https
}

Table mobile_app [icon: mobile, color: #0284c7, note: 'iOS & Android Client'] {
  auth sanctum
  protocol rest
}

Table gateway [icon: gateway, color: #7c3aed, note: 'Reverse Proxy & TLS'] {
  rate_limit enabled
  tls v1.3
}

Table laravel_api [icon: api, color: #16a34a, note: 'Laravel 13 Core Backend'] {
  php v8.5
  auth fortify
}

Table queue_worker [icon: worker, color: #db2777, note: 'Async Jobs & Notifications'] {
  concurrency 4
  retries 3
}

Table postgres [icon: database, color: #0d9488, note: 'Primary Relational Store'] {
  version 16
  search gin_index
}

Table redis [icon: cache, color: #d97706, note: 'Cache, Sessions & Queues'] {
  mode sentinel
  ttl 3600
}

Table object_storage [icon: storage, color: #ea580c, note: 'Media & Exports'] {
  encryption sse
}

TableGroup Clients [color: #2563eb] {
  web_app
  mobile_app
}

TableGroup Edge [color: #7c3aed] {
  gateway
}

TableGroup Application [color: #16a34a] {
  laravel_api
  queue_worker
}

TableGroup Data [color: #0d9488] {
  postgres
  redis
  object_storage
}

Ref: web_app.https > gateway.tls [label: 'HTTPS / Inertia', color: #2563eb]
Ref: mobile_app.rest > gateway.tls [label: 'REST JSON', color: #0284c7]
Ref: gateway.tls > laravel_api.php [label: 'HTTP/2', color: #7c3aed]
Ref: laravel_api.php > postgres.version [label: 'PDO / SQL', color: #0d9488]
Ref: laravel_api.php > redis.mode [label: 'Cache & Lock', color: #d97706]
Ref: laravel_api.php > queue_worker.concurrency [label: 'Dispatch Job', color: #db2777]
Ref: queue_worker.concurrency > postgres.version [label: 'Persist', color: #0d9488]
Ref: queue_worker.concurrency > object_storage.encryption [label: 'Upload S3', color: #ea580c]
`;
