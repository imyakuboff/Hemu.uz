package main

import (
	"fmt"
	"sync"
)

// hub kanallarga obuna: user:{id}, staff, share:{token}.
type hub struct {
	mu   sync.RWMutex
	subs map[string]map[chan []byte]struct{}
}

func newHub() *hub { return &hub{subs: map[string]map[chan []byte]struct{}{}} }

func (h *hub) sub(chs []string) (chan []byte, func()) {
	c := make(chan []byte, 64)
	h.mu.Lock()
	for _, k := range chs {
		if h.subs[k] == nil {
			h.subs[k] = map[chan []byte]struct{}{}
		}
		h.subs[k][c] = struct{}{}
	}
	h.mu.Unlock()
	return c, func() {
		h.mu.Lock()
		for _, k := range chs {
			delete(h.subs[k], c)
			if len(h.subs[k]) == 0 {
				delete(h.subs, k)
			}
		}
		h.mu.Unlock()
	}
}

func (h *hub) pub(ch, event string, data []byte) {
	msg := []byte(fmt.Sprintf("event: %s\ndata: %s\n\n", event, data))
	h.mu.RLock()
	defer h.mu.RUnlock()
	for c := range h.subs[ch] {
		select {
		case c <- msg:
		default: // sekin mijoz: xabar tashlanadi, u baribir holatni API dan qayta oladi
		}
	}
}
