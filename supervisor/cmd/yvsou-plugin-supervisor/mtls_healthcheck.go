// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"crypto/tls"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"strings"
	"time"
)

const (
	mtlsHealthPath       = "/healthz"
	mtlsHealthTimeout    = 3 * time.Second
	mtlsHealthMaxBody    = 4 * 1024
	mtlsHealthStatusGood = "ok"
)

type mtlsHealthResponse struct {
	Status     string `json:"status"`
	InstanceID string `json:"instance_id"`
}

// checkMTLSHealth performs a bounded HTTPS health request. The supplied client
// config must be built by the supervisor's identity verifier; this function
// refuses an unverified TLS config and never follows redirects or uses proxies.
func checkMTLSHealth(ctx context.Context, endpoint string, clientTLS *tls.Config, expectedInstanceID string) error {
	if ctx == nil {
		return errors.New("health-check context is required")
	}
	if !idPattern.MatchString(expectedInstanceID) {
		return errors.New("expected health-check instance ID is invalid")
	}
	if clientTLS == nil || clientTLS.MinVersion < minimumMTLSVersion ||
		len(clientTLS.Certificates) == 0 || clientTLS.VerifyConnection == nil {
		return errors.New("verified TLS 1.3 client identity is required for health checks")
	}

	parsed, err := url.Parse(endpoint)
	if err != nil || parsed.Scheme != "https" || parsed.Host == "" ||
		parsed.User != nil || parsed.RawQuery != "" || parsed.Fragment != "" ||
		(parsed.Path != "" && parsed.Path != "/") {
		return errors.New("health-check endpoint must be an HTTPS origin without path, query, or fragment")
	}

	checkCtx, cancel := context.WithTimeout(ctx, mtlsHealthTimeout)
	defer cancel()
	request, err := http.NewRequestWithContext(checkCtx, http.MethodGet, strings.TrimRight(endpoint, "/")+mtlsHealthPath, nil)
	if err != nil {
		return fmt.Errorf("create mTLS health request: %w", err)
	}
	request.Header.Set("Accept", "application/json")

	transport := &http.Transport{
		TLSClientConfig: clientTLS.Clone(),
		Proxy:           nil,
	}
	defer transport.CloseIdleConnections()
	client := &http.Client{
		Transport: transport,
		Timeout:   mtlsHealthTimeout,
		CheckRedirect: func(*http.Request, []*http.Request) error {
			return http.ErrUseLastResponse
		},
	}
	response, err := client.Do(request)
	if err != nil {
		return fmt.Errorf("authenticated mTLS health request failed: %w", err)
	}
	defer response.Body.Close()
	if response.StatusCode != http.StatusOK {
		return fmt.Errorf("mTLS health endpoint returned HTTP %d", response.StatusCode)
	}
	body, err := io.ReadAll(io.LimitReader(response.Body, mtlsHealthMaxBody+1))
	if err != nil {
		return fmt.Errorf("read mTLS health response: %w", err)
	}
	if len(body) == 0 || len(body) > mtlsHealthMaxBody {
		return errors.New("mTLS health response has an invalid size")
	}
	var health mtlsHealthResponse
	decoder := json.NewDecoder(strings.NewReader(string(body)))
	decoder.DisallowUnknownFields()
	if err := decoder.Decode(&health); err != nil {
		return fmt.Errorf("decode mTLS health response: %w", err)
	}
	if err := decoder.Decode(new(interface{})); err != io.EOF {
		return errors.New("mTLS health response contains trailing data")
	}
	if health.Status != mtlsHealthStatusGood || health.InstanceID != expectedInstanceID {
		return errors.New("mTLS health response does not match the expected instance")
	}
	return nil
}
