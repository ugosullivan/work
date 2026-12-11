# Shift CSV format

Upload rotas under **Shifts → Import CSV**. Every row becomes a **draft** shift. Check the drafts in the **Drafts** tab, fix anything with **Edit**, then click **Confirm drafts**. Until then, drafts don't count in totals and get no reminders.

## The format

A template is in [shifts-template.csv](shifts-template.csv).

```csv
Job,Start Date,Start Time,End Date,End Time,Break (mins),Rate (GBP),Location,Notes
Caprinos,11/12/2026,19:00,12/12/2026,04:00,0,9.00,,
Poole,16/12/2026,22:00,17/12/2026,06:00,0,,0968 - Poole - Wessex Gate Retail Pk,Christmas cover
```

| Column | Required | Rules |
| --- | --- | --- |
| Job | No | The job's name as it is on the **Jobs** page (capitals don't matter). Leave the column out and choose the job when you upload instead. A file with a Job column can mix jobs. |
| Start Date | Yes | `DD/MM/YYYY`. `YYYY-MM-DD` also works. |
| Start Time | Yes | 24-hour `HH:MM`. |
| End Date | No | Leave it out or empty and an end time at or before the start is taken as the next day. |
| End Time | Yes | 24-hour `HH:MM`. |
| Break (mins) | No | Empty uses the job's default break. |
| Rate (GBP) | No | Empty uses the job's hourly rate. |
| Location | No | Kept on the shift. |
| Notes | No | Kept on the shift. |

- **Column order doesn't matter, and other columns are ignored.** So `Day` is fine.
- **Header names are matched loosely.** Capitals, extra spaces and anything in brackets are ignored, and the common alternatives work: `Date` for Start Date, `Start`/`End` for the times. Both employer exports you have import as they are, with no editing.
- **Lines without a date are skipped**, such as a `TOTAL` line.
- **Hours and Pay columns are checked, not stored.** If the file's hours or pay don't match the times, the shift gets a `Check:` note saying what differs, and the import message tells you how many.
- **Pay without a Rate column:** the rate is worked out as Pay ÷ hours. For the Poole export that's £103.01 ÷ 8 = £12.8763/h. So if you work fewer hours, the pay goes down in proportion.
- **Duplicates are skipped.** A row with the same job and start time as an existing shift (other than a cancelled one) isn't imported again. Re-uploading an updated rota only adds the new shifts.
- **Bad rows are skipped with a reason**, such as `Line 4: "31/02/2026" isn't a date`. The rest of the file still imports.

## The two exports you already get

Caprinos (choose **Caprinos** as the job when uploading):

```csv
Day,Date,Start,End,Hours,Rate (GBP),Pay (GBP)
Thu,19/11/2026,17:00,03:00,10,9.00,90.00
TOTAL,,,,109,,981.00
```

Poole (choose the Poole job when uploading):

```csv
Day,Start Date,Start Time,End Date,End Time,Hours,Location,Pay (GBP)
Wed,16/12/2026,22:00,17/12/2026,06:00,8,0968 - Poole - Wessex Gate Retail Pk,103.01
```
