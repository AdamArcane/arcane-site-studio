import { text } from 'node:stream/consumers';
import { renderToPipeableStream } from 'react-dom/server';
import { PublishedPage } from './published-page';
import type { PublishedPageData } from './published-page';

// Reads one page as JSON from stdin and writes its HTML to stdout.
const page: PublishedPageData = JSON.parse(await text(process.stdin));

const stream = renderToPipeableStream(<PublishedPage page={page} />, {
    // Waits for lazy parts such as chosen icons, so they are in the HTML.
    onAllReady: () => stream.pipe(process.stdout),
    // A partial page is worse than rendering in the browser, so report failure.
    onError: (error) => {
        process.stderr.write(String(error));
        process.exitCode = 1;
    },
});
