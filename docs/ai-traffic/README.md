# AI traffic

When someone asks ChatGPT, Claude or Perplexity a question, the assistant may open one of your pages to answer it. The person often reads the answer without ever visiting your website. The **AI traffic** page shows you these reads, next to the visits that AI assistants do send you.

## Set it up

AI assistants do not run the tracking script, so your website's server has to tell Petitstats about them.

Open **AI traffic** in the dashboard and click **Set up AI traffic**. Only administrators can see the code, because it holds a secret key. Then choose what suits you.

- **AI agent** gives you a text to paste into Claude Code, Codex, Cursor or another coding agent, opened in the folder of your website. It works with any website that has a server, and you do not have to touch the code.
- **Your technology** gives you the code to paste yourself. There is one for Next.js, Nuxt, SvelteKit, Astro, Express, WordPress, Laravel, PHP, Django, Flask, FastAPI and Rails.
- **Cloudflare** suits any website whose domain goes through Cloudflare. Choose it when your website is static, or when its pages are kept in Cloudflare's cache.

A static website that does not go through Cloudflare, on GitHub Pages for instance, cannot report AI traffic.

Keep the key on your server. Do not put it in a page, or in a public repository.

## Check that it works

Put your website online, then ask ChatGPT to read one of your pages.

> Read this page and summarise it https://example.com/pricing

The read appears on the **AI traffic** page within a minute. If nothing shows up, ask again with another page, because the assistant may answer from a copy it already has. Check too that the page is not served by a cache in front of your website, such as a CDN, since your server does not see those requests. If that cache is Cloudflare, choose **Cloudflare** in the setup.

## Read the figures

The chart shows a curve for each AI. Switch to **Total** to see them all together, or to **Visits** to compare the people they send you.

Click an AI, above the figures or in a list, to see only what it does. Click a page to see which AI reads it, and since when. Click again to go back to everything.

- **Pages read for an answer** counts the times an assistant opened one of your pages while answering someone.
- **Visits from AI** counts the people who came to your website from an assistant. Petitstats measures it without any setup.
- **Pages crawled** counts the pages collected by robots such as GPTBot, for a search index or to train a model. Nobody was waiting for an answer.

**Pages each AI relies on** has a column for each AI. The darker a cell, the more often that AI reads the page.

A page that is read often but brings few visits is one that AI uses to answer in your place.

A read is not a mention. The assistant may open your page without quoting you, and it may also mention you from memory without opening anything, which no website can see.

Copilot reads pages under the name of Bing, and the Gemini app mostly answers from Google's search index. You see the visits they send, but few or none of their reads.

## Impostors

Any program can pretend to be ChatGPT, and some do to look for security holes. Petitstats checks each robot against the addresses its company publishes, and leaves the impostors out. Their number is shown at the bottom of the page.

Some companies, such as Meta, do not publish their addresses. Their robots are marked **not verified**.

If your own ChatGPT test is counted as an impostor, your website is sending the address of a proxy instead of the robot's. Give the text of the **AI agent** choice to a coding agent, it explains what to look for.

## Privacy

Petitstats stores the name of the robot, the page and the time. The address is only used for the check, and it is not kept. Your visitors are not concerned, because only AI robots are reported.
