// Startup file for cPanel "Setup Node.js App" (Passenger), which loads CommonJS: it starts the ES module server.
import('./server.mjs').catch((error) => {
    console.error(error);
    process.exit(1);
});
