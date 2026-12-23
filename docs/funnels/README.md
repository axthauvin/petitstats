# Funnels, goals and journeys

The **Funnels** page shows how visitors move through your website, from the page views and [events](../tracking/README.md) you already record.

- A **funnel** follows several steps in order and shows how many visits continue from one to the next.
- A **goal** follows a single action that matters to you, such as a sign-up.
- A **journey** shows the paths visitors took between an entry and an exit.

## Create one

1. Open **Funnels**, choose **Funnels**, **Goals** or **Journeys**, then click **Create**.
2. Give it a name.
3. For each step, search for a page or an event and pick it in the list.
4. Click **Save**.

Steps count in the order you give them. A visit that does them in another order stops at the last step it reached in order. A visit counts once per step, even if it sees the same page several times.

## Group several pages

Use `*` in a page to count several pages as one step. It replaces any text, including `/`.

| Page                  | Pages counted                                                  |
| --------------------- | -------------------------------------------------------------- |
| `/blog/*`             | Every page under `/blog/`, but not `/blog` itself              |
| `/blog/guide*`        | `/blog/guide` and every page whose address starts the same way |
| `/products/*/reviews` | The reviews page of every product                              |
| `/blog`               | Only `/blog`                                                   |

While you type, Petitstats shows how many of your pages match, with a few examples. If none matches, check the address. You can still save the step, and it will count the visits to come.

## Only count visits that start on a page

Turn on **Visit starts here** on the first step to only count the visits that landed on that page. For example, use it with `/blog/*` to see whether the people who arrive on an article from a search engine go further.

Leave it off to count every visit that saw the page, at any moment.

## Read a journey

Every visit that reached the exit counts, however long it took. When a path is very long, Petitstats shows its first steps, then how many steps are hidden, then the exit.
