# Embed lessons

Phase 2, step 14. Embed is a new lesson type. It shows content from an allowed outside service inside the lesson
page: slides, a document, a form, an interactive presentation, or a YouTube or Vimeo video.

## Adding one

1. In the course's curriculum, add a lesson and choose the **Embed** type.
2. On the lesson page, paste the item's **share link** into **Share link** and save. The item must be shared so
   anyone with the link can view it. A preview appears above the form.
3. Publish. A lesson cannot be published without a valid link. The notes field is optional and shows under the
   frame.

## Allowed services

| Service                       | Paste a link like                              | Shown as                                        |
| ----------------------------- | ---------------------------------------------- | ----------------------------------------------- |
| YouTube, Vimeo                | `https://youtu.be/…`, `https://vimeo.com/123…` | Their player (YouTube without tracking cookies) |
| Google Docs / Slides / Sheets | `https://docs.google.com/document/d/…/edit`    | `/preview` or `/embed`                          |
| Google Forms                  | `https://docs.google.com/forms/d/e/…/viewform` | `?embedded=true`                                |
| Google Drive file             | `https://drive.google.com/file/d/…/view`       | `/preview`                                      |
| Microsoft Forms               | `https://forms.office.com/r/…`                 | `?embed=true`                                   |
| Canva                         | `https://www.canva.com/design/…/view`          | `view?embed`                                    |
| Genially                      | `https://view.genial.ly/<id>/…`                | `https://view.genial.ly/<id>`                   |

The server builds the embed address itself from the link, so a lesson can never frame any other site. This
prevents, for example, a look-alike sign-in page. Any other address is refused when saving. The frame is sandboxed
(scripts, forms, pop-ups and presentation only).

The conversion rules for Google, Microsoft, Canva and Genially follow those services' usual embed formats from
memory. They are not checked against each service's current documentation. If a service changes its format, the
saved link still works, and only `App\Support\Embed\LessonEmbed` needs a fix.

## Progress

Embed lessons count like text lessons: the student marks them done. M3een cannot see inside the frame, so it cannot
tell whether a form was submitted or a video was watched to the end.

## Code

- `lessons.embed_url`, with type `embed` added to `lessons_type_check`.
- `App\Support\Embed\LessonEmbed`.
- `LessonController::update` checks the `embed_url` field and treats a lesson with a valid link as having content.
- `LearnController` sends `lesson.embed`.
- `resources/js/components/learning/embed-frame.tsx`.
- Tests: `tests/Unit/LessonEmbedTest.php` and `tests/Feature/Courses/EmbedLessonTest.php`.
