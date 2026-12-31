package uz.yogo.core;

import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.nio.charset.StandardCharsets;

/** Go xizmatidan jonli xabarlar (SSE). Aloqa uzilsa o'zi qayta ulanadi. */
public final class Live {
    public interface Listener { void on(String event, String json); }

    /** SSE matnini hodisalarga ajratadi. */
    static final class Parser {
        private final Listener l;
        private String event = "message";
        private final StringBuilder data = new StringBuilder();

        Parser(Listener l) { this.l = l; }

        void line(String s) {
            if (s.isEmpty()) {
                if (data.length() > 0) l.on(event, data.toString());
                event = "message";
                data.setLength(0);
            } else if (s.startsWith("event:")) event = s.substring(6).trim();
            else if (s.startsWith("data:")) {
                if (data.length() > 0) data.append('\n');
                data.append(s.substring(5).trim());
            }
        }
    }

    private volatile boolean stop;
    private volatile HttpURLConnection conn;
    private final Thread thread;

    public Live(Api api, String rt, Listener l) {
        thread = new Thread(() -> {
            int wait = 1000;
            while (!stop) {
                try {
                    HttpURLConnection c = api.open("GET", rt + "/events", "text/plain");
                    c.setReadTimeout(60000); // server vaqti-vaqti bilan ping yuboradi
                    conn = c;
                    try (BufferedReader r = new BufferedReader(new InputStreamReader(c.getInputStream(), StandardCharsets.UTF_8))) {
                        Parser p = new Parser(l);
                        wait = 1000;
                        for (String s; !stop && (s = r.readLine()) != null; ) p.line(s);
                    }
                } catch (IOException e) {
                    // pastda kutib, qayta ulanamiz
                }
                if (stop) return;
                try { Thread.sleep(wait); } catch (InterruptedException e) { return; }
                wait = Math.min(wait * 2, 30000);
            }
        }, "yogo-live");
        thread.setDaemon(true);
        thread.start();
    }

    public void close() {
        stop = true;
        thread.interrupt();
        HttpURLConnection c = conn;
        if (c != null) new Thread(c::disconnect).start();
    }
}
