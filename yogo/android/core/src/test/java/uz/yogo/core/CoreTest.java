package uz.yogo.core;

import static org.junit.Assert.*;

import java.util.ArrayList;
import java.util.List;
import org.json.JSONObject;
import org.junit.Test;

public class CoreTest {
    @Test public void money() {
        assertEquals("0\u00a0so'm", Money.som(0));
        assertEquals("950\u00a0so'm", Money.som(950));
        assertEquals("-1\u00a0234\u00a0567\u00a0so'm", Money.som(-1234567));
    }

    @Test public void answer() throws Exception {
        assertEquals(5, ((JSONObject) Api.parse("{\"ok\":true,\"data\":{\"id\":5}}")).getInt("id"));
        ApiException e = assertThrows(ApiException.class, () -> Api.parse("{\"ok\":false,\"error\":\"no_money\",\"message\":\"Pul yo'q\"}"));
        assertEquals("no_money", e.code);
        assertEquals("Pul yo'q", e.getMessage());
        assertEquals("server", assertThrows(ApiException.class, () -> Api.parse("<html>502")).code);
    }

    @Test public void taklifVaqti() {
        assertEquals(25, LineService.left("{\"ride_id\":7,\"left\":25}"));
        assertEquals(15, LineService.left("buzuq"));
        assertEquals(3, LineService.left("{\"left\":0}"));
    }

    @Test public void radarOldinda() {
        // Haydovchi shimolga ketyapti; 300 m oldinda, orqada va yonma-yon ko'chada radar
        double la = 41.3, ln = 69.28, m = 1 / 111320.0, w = m / Math.cos(Math.toRadians(la));
        double[] ahead = {la + 300 * m, ln + 15 * w, 60}, behind = {la - 100 * m, ln, 40}, side = {la + 120 * m, ln + 110 * w, 50};
        double[][] l = {behind, side, ahead};
        Radar.Hit h = Radar.find(l, la, ln, 2, 60);
        assertEquals(60, h.kmh); assertEquals(300, h.meters, 3);
        assertEquals(40, Radar.find(l, la, ln, 180, 60).kmh);
        org.junit.Assert.assertNull(Radar.find(l, la, ln, 270, 60));
        org.junit.Assert.assertNull("to'xtab turganda", Radar.find(l, la, ln, 0, 5));
        double[][] far = {{la + 600 * m, ln, 100}};
        org.junit.Assert.assertNull("60 da 600 m hali erta", Radar.find(far, la, ln, 0, 60));
        assertEquals(100, Radar.find(far, la, ln, 358, 100).kmh);
    }

    @Test public void radarOvozi() {
        double la = 41.3, ln = 69.28, m = 1 / 111320.0; double[][] l = {{la, ln, 60}, {la + 20 * m, ln, 60}}; Radar r = new Radar(); List<String> said = new ArrayList<>();
        for (int k = 0; k < 2; k++) for (int d = 1500; d > -1500; d -= 50) { double p = la - d * m; String s = r.say(Radar.find(l, p, ln, 0, 80), p, ln); if (s != null) said.add(s); }
        assertEquals("har o'tishda bir marta aytadi, bir marta eslatadi", List.of("60", "slow", "60", "slow"), said);
        Radar q = new Radar(); said.clear();
        for (int d = 900; d > 0; d -= 20) { double p = la - d * m; String s = q.say(Radar.find(new double[][] {{la, ln, 0}}, p, ln, 0, 90), p, ln); if (s != null) said.add(s); }
        assertEquals(List.of("0"), said);
        assertEquals(2, Radar.parse("[[41.1,69.2,60],[41.2,69.3,0]]").length); assertEquals(0, Radar.parse("buzuq").length);
    }

    @Test public void safarTugadi() {
        org.junit.Assert.assertTrue(TripService.over("{\"id\":7,\"status\":\"done\"}", 7));
        org.junit.Assert.assertFalse(TripService.over("{\"id\":8,\"status\":\"done\"}", 7));
        org.junit.Assert.assertFalse(TripService.over("{\"id\":7,\"status\":\"arrived\"}", 7));
    }

    @Test public void sse() {
        List<String> got = new ArrayList<>();
        Live.Parser p = new Live.Parser((e, d) -> got.add(e + "=" + d));
        for (String s : new String[] {"retry: 3000", "event: hello", "data: {}", "", ": ping", "", "event: offer", "data: {\"ride_id\":7}", ""}) p.line(s);
        assertEquals(List.of("hello={}", "offer={\"ride_id\":7}"), got);
    }
}
