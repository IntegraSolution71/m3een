# Library and blog

Phase 2, step 7 (roadmap #13).

The academy's library on its own site: **articles** (blog posts) and
**resources** (files to download with a short description).

## On the site

- **Library** (`/library`) appears in the site menu once at least one post
  is published. Visitors filter by articles or resources, by category, and
  search titles and summaries. 12 posts per page, newest first.
- A post (`/library/<address>`) shows its cover, summary, text, downloads
  and up to three more posts of the same type. Text is plain paragraphs: no
  HTML is stored or shown.
- Downloads are open to **everyone**, or to **signed-in members only**
  (people who belong to this academy). A visitor sees the file list with a
  "sign in" note. Each download is counted.
- Drafts are not found on the site.

## Writing (staff)

**Library** (`/manage/library`) is for people with `settings.manage` or
`marketing.manage` on the whole academy (owner and academy admin by default).

- Create a post with a title and type; its address comes from the title
  (letters, numbers and dashes; Arabic letters are allowed when edited) and
  stays unique in the academy.
- Edit title, summary, text, type, category, address, who can download and
  status. The first publish sets the publish date.
- Cover image: PNG, JPG or WebP, same limits as course covers.
- Downloads: same file types and size limit as lesson files (PDF, Office,
  ZIP, images, MP3, text; 50 MB by default). Each file counts against the
  academy's storage, like other files.
- Deleting a post removes its files from storage.

## Data

| Table           | Purpose                                                                                |
| --------------- | -------------------------------------------------------------------------------------- |
| `library_posts` | kind, address, title, summary, text, category, cover, who can download, status, author |
| `library_files` | post, stored file (`files.purpose = library_file`), title, position, download count    |

Both tables carry `tenant_id` with forced row-level security and
tenant-scoped foreign keys. New file purposes: `library_cover`,
`library_file`.

## Not included

- Rich text (headings, links, images inside the text).
- Comments on posts.
- Reordering downloads by drag and drop (they keep the order added).

## Tests

`tests/Feature/Library/LibraryTest.php` (writing and publishing, filters,
download count, members-only files, permissions, unique addresses, file
types, cleanup). The cross-academy sweep covers the new addresses,
including another academy's post address.
