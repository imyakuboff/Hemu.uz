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
