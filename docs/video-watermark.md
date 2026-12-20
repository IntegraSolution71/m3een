# Student watermark on lesson videos

Phase 2, step 13. An academy can show each student's **name and e-mail** moving over its lesson videos. If someone
records the screen and shares the recording, it shows whose account made it. The setting is **off** by default.

## Turning it on

**Manage → Students → Name on videos → Turn on.** People with `settings.manage` can change it, and each change is
written to the audit log (`learning.video_watermark_changed`).

## What students see

- The text "Name · e-mail" moves to a new spot every 7 seconds, in semi-transparent white with a light shadow. It
  cannot be clicked or selected.
- The player's own full-screen button would cover the watermark, so it is turned off. A **Full screen** button
  under the video makes the whole box full screen instead, and the watermark stays visible.
- Staff who preview a course see the plain player.

## Limits (plain words)

- This **discourages** sharing and makes it traceable. It does **not** stop a recording. The text is drawn by the
  page on top of the video, not burned into the video file, so a technical person can hide it with browser tools.
- Most iPhones do not allow a page element to go full screen. There the video plays inline with the watermark.
- Bunny Stream's own watermark is a fixed logo for the whole library, the same for everyone. It is separate from
  this feature and can be used too.

## Code

- `academy_settings.video_watermark` (boolean).
- `PUT /manage/students/video-watermark` (`StudentDeviceController::updateWatermark`).
- `LearnController` sends `lesson.video.watermark` to enrolled students only.
- `resources/js/components/learning/video-player.tsx`.
- Tests: `tests/Feature/Courses/VideoWatermarkTest.php`.
